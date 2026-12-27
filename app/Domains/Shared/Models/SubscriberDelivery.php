<?php

namespace App\Domains\Shared\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message sent, or refused, to a job-alert subscriber. The send log an
 * admin reads in the panel (People, Send log).
 *
 * @property int $id
 * @property int $subscriber_id
 * @property string $channel
 * @property string $kind
 * @property string $status
 * @property string|null $subject
 * @property int $jobs_count
 * @property int $matched_count
 * @property string|null $error
 * @property Carbon|null $created_at
 */
class SubscriberDelivery extends Model
{
    /** The newsletter itself: new jobs matching the subscriber. */
    public const DIGEST = 'digest';

    /** The confirmation after subscribing or changing preferences. */
    public const WELCOME = 'welcome';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const UPDATED_AT = null;

    protected $fillable = ['subscriber_id', 'channel', 'kind', 'status', 'subject', 'jobs_count', 'matched_count', 'error', 'created_at'];

    protected function casts(): array
    {
        return [
            'jobs_count' => 'integer',
            'matched_count' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Subscriber, $this> */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}
