<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;

class DealEventService
{
    public function record(
        Transaction $transaction,
        User $actor,
        string $eventType,
        string $statusType,
        ?string $fromStatus,
        ?string $toStatus,
        array $metadata = [],
    ): void {
        $transaction->events()->create([
            'actor_user_id' => $actor->id,
            'event_type' => $eventType,
            'status_type' => $statusType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'metadata' => $metadata ?: null,
        ]);
    }
}
