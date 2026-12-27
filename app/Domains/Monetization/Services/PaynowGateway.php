<?php

namespace App\Domains\Monetization\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paynow Zimbabwe client (hosted web checkout + express mobile money).
 *
 * Ported from the BillPro PaynowService, which is already live against the same
 * merchant account. Hash rules (SHA512 over the values in order + key, uppercased)
 * and the lowercase-key quirk on remote transactions are preserved exactly.
 *
 * @see https://developers.paynow.co.zw/docs/initiate_transaction.html
 */
class PaynowGateway
{
    private const WEB_URL = 'https://www.paynow.co.zw/interface/initiatetransaction';
    private const MOBILE_URL = 'https://www.paynow.co.zw/interface/remotetransaction';

    /** @return array{id: string, key: string}|null */
    public function account(string $currency): ?array
    {
        $account = config('services.paynow.accounts.'.strtoupper($currency));

        if (empty($account['id']) || empty($account['key'])) {
            return null;
        }

        return ['id' => (string) $account['id'], 'key' => (string) $account['key']];
    }

    public function isConfigured(string $currency): bool
    {
        return $this->account($currency) !== null;
    }

    /** @return array{redirect: ?string, pollurl: ?string, instructions: ?string, paynowreference: ?string} */
    public function initiate(PaynowCharge $order): array
    {
        $account = $this->require($order);
        $fields = $this->fields($order, $account['id']);
        $fields['hash'] = $this->hash($fields, $account['key']);

        return $this->process(Http::asForm()->timeout(25)->post(self::WEB_URL, $fields)->body(), $account['key']);
    }

    /** @return array{redirect: ?string, pollurl: ?string, instructions: ?string, paynowreference: ?string} */
    public function initiateMobile(PaynowCharge $order, string $phone, string $method): array
    {
        $account = $this->require($order);
        $fields = $this->fields($order, $account['id']);
        $fields['phone'] = $phone;
        $fields['method'] = strtolower($method);
        // Paynow SDK quirk: remote-transaction request hashes use the lowercased key.
        $fields['hash'] = $this->hash($fields, strtolower($account['key']));

        return $this->process(Http::asForm()->timeout(25)->post(self::MOBILE_URL, $fields)->body(), $account['key']);
    }

    /**
     * Ask Paynow for the order's current state. Returns the verified payload, or
     * null when the response cannot be trusted (bad hash) or the call failed.
     *
     * @return array<string, string>|null
     */
    public function poll(PaynowCharge $order): ?array
    {
        $account = $this->account($order->currency);

        if ($account === null || ! $order->pollUrl) {
            return null;
        }

        $data = $this->parse(Http::timeout(15)->post($order->pollUrl)->body());

        return $this->verify($data, $account['key']) ? $data : null;
    }

    /** @param array<string, mixed> $data */
    public function verifyCallback(array $data, string $currency): bool
    {
        $account = $this->account($currency);

        return $account !== null && $this->verify($data, $account['key']);
    }

    public function isPaid(string $status): bool
    {
        return in_array(strtolower(trim($status)), ['paid', 'awaiting delivery', 'delivered'], true);
    }

    public function isFailed(string $status): bool
    {
        return in_array(strtolower(trim($status)), ['cancelled', 'failed', 'disputed', 'refunded'], true);
    }

    /** @return array{id: string, key: string} */
    private function require(PaynowCharge $order): array
    {
        return $this->account($order->currency)
            ?? throw new RuntimeException("Paynow is not configured for {$order->currency}.");
    }

    /**
     * Field order matters: the hash is computed over the values in this order.
     *
     * @return array<string, string>
     */
    private function fields(PaynowCharge $order, string $id): array
    {
        return array_map(fn ($v) => trim((string) $v), [
            'resulturl' => $order->resultUrl,
            'returnurl' => $order->returnUrl,
            'reference' => $order->reference,
            'amount' => number_format($order->amount / 100, 2, '.', ''),
            'id' => $id,
            'additionalinfo' => $order->info,
            'authemail' => $order->email,
            'status' => 'Message',
        ]);
    }

    /** @return array{redirect: ?string, pollurl: ?string, instructions: ?string, paynowreference: ?string} */
    private function process(string $body, string $key): array
    {
        $data = $this->parse($body);

        if (strtolower($data['status'] ?? '') !== 'ok') {
            throw new RuntimeException('Paynow rejected the request: '.($data['error'] ?? $data['Error'] ?? 'unknown error'));
        }

        if (! $this->verify($data, $key)) {
            throw new RuntimeException('Paynow response hash verification failed.');
        }

        return [
            'redirect' => $data['browserurl'] ?? null,
            'pollurl' => $data['pollurl'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'paynowreference' => $data['paynowreference'] ?? null,
        ];
    }

    /** @param array<string, mixed> $fields */
    public function hash(array $fields, string $key): string
    {
        $concat = '';

        foreach ($fields as $name => $value) {
            if (strtolower((string) $name) !== 'hash') {
                $concat .= $value;
            }
        }

        return strtoupper(hash('sha512', $concat.$key));
    }

    /** @param array<string, mixed> $data */
    private function verify(array $data, string $key): bool
    {
        return ! empty($data['hash']) && hash_equals($this->hash($data, $key), strtoupper((string) $data['hash']));
    }

    /** @return array<string, string> */
    private function parse(string $body): array
    {
        $out = [];

        foreach (explode('&', trim($body)) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $out[urldecode($k)] = urldecode($v);
        }

        return $out;
    }
}
