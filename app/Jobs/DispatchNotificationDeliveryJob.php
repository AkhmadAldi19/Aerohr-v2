<?php

namespace App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use App\Models\NotificationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tenant-aware email delivery job foundation (Checkpoints 4.14 & 4.15).
 * Restores and cleans up TenantContext, revalidates active tenant & user, tracks delivery status,
 * and never stores secrets or sensitive HR payloads in queue data.
 */
class DispatchNotificationDeliveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function __construct(?int $tenantId, public int $deliveryId)
    {
        $this->tenantId = (int) ($tenantId ?? 0);
    }

    public function handle(): void
    {
        $execute = function (): void {
            $delivery = NotificationDelivery::query()->with(['notification', 'user.tenant'])->find($this->deliveryId);
            if (! $delivery || in_array($delivery->status, ['accepted', 'cancelled', 'suppressed'], true)) {
                return;
            }

            if ($delivery->attempts >= $delivery->max_attempts) {
                $delivery->update(['status' => 'failed', 'last_error' => 'Max delivery attempts reached', 'processed_at' => now()]);

                return;
            }

            if ($this->tenantId > 0 && (int) $delivery->tenant_id !== $this->tenantId) {
                $delivery->update(['status' => 'cancelled', 'last_error' => 'Tenant mismatch', 'processed_at' => now()]);

                return;
            }

            $user = $delivery->user;
            $notif = $delivery->notification;
            if (! $user || ! $user->is_active || ! $notif || ($user->tenant && ! $user->tenant->is_active)) {
                $delivery->update(['status' => 'cancelled', 'last_error' => 'Recipient/tenant inactive or notification missing', 'processed_at' => now()]);

                return;
            }

            $delivery->update([
                'status' => 'processing',
                'attempts' => $delivery->attempts + 1,
            ]);

            try {
                // Uses configured Laravel transport (array/log in local & test; never sends real external mail in dev)
                Mail::raw($notif->message, function ($mail) use ($user, $notif): void {
                    $mail->to($user->email)->subject('[AEROHR] ' . $notif->title);
                });

                $delivery->update([
                    'status' => 'accepted',
                    'last_error' => null,
                    'processed_at' => now(),
                ]);
            } catch (Throwable $e) {
                $delivery->update([
                    'status' => 'failed',
                    'last_error' => mb_substr($e->getMessage(), 0, 240),
                    'processed_at' => now(),
                ]);
                throw $e;
            }
        };

        if ($this->tenantId > 0) {
            $tenant = \App\Models\Tenant::query()->find($this->tenantId);
            if (! $tenant || ! $tenant->is_active) {
                NotificationDelivery::query()
                    ->where('id', $this->deliveryId)
                    ->whereIn('status', ['queued', 'processing', 'failed'])
                    ->update([
                        'status' => 'cancelled',
                        'last_error' => 'Tenant suspended or inactive',
                        'processed_at' => now(),
                    ]);

                return;
            }
            $this->runInTenantContext($execute);
        } else {
            $execute();
        }
    }
}
