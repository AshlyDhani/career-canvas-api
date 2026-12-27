<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Models\AdPackage;
use App\Domains\Advertising\Support\CreativeSpec;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Makes a booking and starts its payment. The price is always the package's
 * own: nothing the browser sends can change what is charged.
 */
class CampaignCheckout
{
    public function __construct(private readonly PaynowGateway $paynow) {}

    /**
     * Check the uploads against what the package needs, before anything is
     * saved. Returns each accepted file with its size.
     *
     * @param  array<string, UploadedFile|null>  $files  field => upload
     * @return array<string, array{file: UploadedFile, width: int, height: int}>
     *
     * @throws ValidationException naming the field that is missing or the wrong size
     */
    public function artwork(string $kind, string $shape, array $files, bool $allRequired = true): array
    {
        $accepted = [];
        $errors = [];

        foreach (CreativeSpec::for($kind, $shape)['images'] as $field => $rule) {
            $file = $files[$field] ?? null;

            if (! $file instanceof UploadedFile) {
                if ($rule['required'] && $allRequired) {
                    $errors[$field] = ["Upload your {$rule['label']} ({$rule['hint']})."];
                }

                continue;
            }

            [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

            if ($problem = CreativeSpec::problem($rule, (int) $width, (int) $height)) {
                $errors[$field] = [$problem];

                continue;
            }

            $accepted[$field] = ['file' => $file, 'width' => (int) $width, 'height' => (int) $height];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $accepted;
    }

    /**
     * Save the booking. Its payment is started separately (pay).
     *
     * @param  array<string, mixed>  $data  validated fields
     * @param  array<string, array{file: UploadedFile, width: int, height: int}>  $artwork  from artwork()
     */
    public function book(User $user, AdPackage $package, int $days, array $data, array $artwork): AdCampaign
    {
        $campaign = new AdCampaign([
            'public_token' => Str::random(40),
            'user_id' => $user->getKey(),
            'ad_package_id' => $package->getKey(),
            'package_code' => $package->code,
            'package_name' => $package->name,
            'kind' => $package->kind,
            'shape' => $package->shape,
            'positions' => array_values(array_filter((array) $package->positions)),
            'company' => $data['company'],
            'contact_name' => $data['contact_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'target_url' => $data['target_url'],
            'headline' => $data['headline'] ?? null,
            'body' => $data['body'] ?? null,
            'cta' => $data['cta'] ?? null,
            'alt_text' => $data['alt_text'] ?? null,
            'notes' => $data['notes'] ?? null,
            'days' => $days,
            'requested_start' => $data['start_date'] ?? null,
            'amount' => (int) $package->priceFor($days),
            'currency' => (string) config('advertising.currency', 'USD'),
            'payment_method' => $data['method'],
        ]);

        $this->attach($campaign, $artwork);
        $campaign->save();

        return $campaign;
    }

    /**
     * Put new artwork on a booking (the client replacing what was rejected).
     * Files it replaces are deleted.
     *
     * @param  array<string, array{file: UploadedFile, width: int, height: int}>  $artwork
     */
    public function attach(AdCampaign $campaign, array $artwork): void
    {
        $columns = [
            'image' => ['image_path', 'image_width', 'image_height'],
            'narrow_image' => ['narrow_image_path', 'narrow_width', 'narrow_height'],
        ];

        foreach ($artwork as $field => $upload) {
            [$path, $width, $height] = $columns[$field];
            $old = $campaign->{$path};

            $stored = $upload['file']->storePublicly((string) config('advertising.upload_folder', 'partners'), 'public');

            $campaign->{$path} = 'storage/'.$stored;
            $campaign->{$width} = $upload['width'];
            $campaign->{$height} = $upload['height'];

            if (is_string($old) && str_starts_with($old, 'storage/')) {
                Storage::disk('public')->delete(substr($old, 8));
            }
        }
    }

    /** Whether Paynow can take a payment right now. */
    public function online(): bool
    {
        return $this->paynow->isConfigured((string) config('advertising.currency', 'USD'));
    }

    /**
     * Start the payment, or start it again after one that failed.
     *
     * A bank transfer starts nothing: the booking waits for the office to mark
     * it paid. For Paynow, the result says where to send the browser (card) or
     * what to tell the payer (mobile money).
     *
     * @return array{redirect: ?string, instructions: ?string}
     *
     * @throws RuntimeException when the payment could not be started; the booking is kept
     */
    public function pay(AdCampaign $campaign, string $method, ?string $phone = null): array
    {
        if ($method === AdCampaign::METHOD_TRANSFER) {
            $campaign->forceFill([
                'payment_method' => $method,
                'payment_status' => AdCampaign::PAY_PENDING,
                'paynow_poll_url' => null,
            ])->save();

            return ['redirect' => null, 'instructions' => null];
        }

        if (! $this->online()) {
            throw new RuntimeException('Online payment is not available right now. Choose bank transfer, or try again later.');
        }

        $campaign->forceFill([
            'payment_method' => $method,
            'payment_status' => AdCampaign::PAY_PENDING,
            'payment_attempts' => $campaign->payment_attempts + 1,
            'paynow_poll_url' => null,
        ])->save();

        try {
            $result = $method === 'web'
                ? $this->paynow->initiate($campaign->toCharge())
                : $this->paynow->initiateMobile($campaign->toCharge(), (string) $phone, $method);
        } catch (Throwable $e) {
            Log::warning('Paynow advert payment could not be started', ['campaign' => $campaign->getKey(), 'method' => $method, 'reason' => $e->getMessage()]);
            $campaign->forceFill(['payment_status' => AdCampaign::PAY_FAILED])->save();

            throw new RuntimeException('We could not start the payment. Check the details and try again, or choose another way to pay.', previous: $e);
        }

        $campaign->forceFill([
            'paynow_poll_url' => $result['pollurl'],
            'paynow_reference' => $result['paynowreference'],
        ])->save();

        return ['redirect' => $result['redirect'], 'instructions' => $result['instructions']];
    }

    /** "+263 77 123 4567" and "771234567" both become "0771234567". */
    public static function phone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '263')) {
            return '0'.substr($digits, 3);
        }

        return (str_starts_with($digits, '7') && strlen($digits) === 9) ? '0'.$digits : $digits;
    }
}
