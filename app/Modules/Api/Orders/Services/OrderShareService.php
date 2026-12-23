<?php

namespace App\Modules\Api\Orders\Services;

use App\Models\LinkedAccount;
use App\Models\Order;
use App\Models\OrderSharedPassenger;
use App\Models\SavedPassenger;
use App\Models\User;
use App\Modules\Notifications\Events\PassengerActionDue;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderShareService
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {
    }

    public function syncShares(Order $order, User $owner): void
    {
        if (! $this->isShareableStatus($order->status)) {
            return;
        }

        $passengers = $this->passengersFromOrder($order);
        $createdViewerIds = [];

        foreach ($passengers as $passenger) {
            $viewer = $this->resolveLinkedViewer($owner, $passenger);

            if ($viewer === null || (int) $viewer->id === (int) $owner->id) {
                continue;
            }

            $share = OrderSharedPassenger::query()->firstOrCreate(
                [
                    'order_id' => $order->id,
                    'user_id' => $viewer->id,
                ],
                [
                    'saved_passenger_id' => $this->ownedPassengerId($owner, $passenger),
                ],
            );

            if ($share->wasRecentlyCreated) {
                $createdViewerIds[] = $viewer;
            }
        }

        foreach ($createdViewerIds as $viewer) {
            $this->notify(
                $viewer,
                'ORDER_SHARED',
                [
                    'booker_name' => $owner->full_name ?: $owner->name ?: 'Customer',
                    'order_id' => (string) $order->id,
                    'order_reference' => $order->booking_reference ?: (string) $order->id,
                    'deep_link' => '/my-orders/'.$order->id,
                    'service_type' => $order->service_type,
                ],
                $order->id,
            );
        }
    }

    public function notifySharedPassengersOfStatusChange(Order $order, ?string $previousStatus): void
    {
        if ($previousStatus === null || $previousStatus === $order->status) {
            return;
        }

        $shares = OrderSharedPassenger::query()
            ->with('user')
            ->where('order_id', $order->id)
            ->get();

        foreach ($shares as $share) {
            if (! $share->user instanceof User) {
                continue;
            }

            $this->notify(
                $share->user,
                'ORDER_STATUS_CHANGED',
                [
                    'order_id' => (string) $order->id,
                    'order_reference' => $order->booking_reference ?: (string) $order->id,
                    'order_status' => $order->status,
                    'deep_link' => '/my-orders/'.$order->id,
                    'service_type' => $order->service_type,
                ],
                $order->id,
            );
        }
    }

    public function viewerRole(User $user, Order $order): string
    {
        return (int) $order->customer_id === (int) $user->id ? 'owner' : 'passenger';
    }

    public function canView(User $user, Order $order): bool
    {
        if (! $user->isCustomerAccount()) {
            return false;
        }

        if ((int) $order->customer_id === (int) $user->id) {
            return true;
        }

        return OrderSharedPassenger::query()
            ->where('order_id', $order->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function presentForViewer(array $payload, User $viewer, Order $order): array
    {
        $role = $this->viewerRole($viewer, $order);
        $payload['viewer_role'] = $role;
        $payload['shared_with_me'] = $role === 'passenger';

        if ($role === 'owner') {
            return $payload;
        }

        unset(
            $payload['payment'],
            $payload['payment_status'],
            $payload['request_payload'],
            $payload['response_payload'],
            $payload['contact'],
        );

        $payload['passengers'] = $this->redactPassengers(
            is_array($payload['passengers'] ?? null) ? $payload['passengers'] : [],
            $viewer,
        );
        $payload['guests'] = $this->redactPassengers(
            is_array($payload['guests'] ?? null) ? $payload['guests'] : [],
            $viewer,
        );

        return $payload;
    }

    public function isShareableStatus(string $status): bool
    {
        return in_array($status, [
            Order::STATUS_CONFIRMED,
            Order::STATUS_TICKETED,
            Order::STATUS_COMPLETED,
        ], true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function passengersFromOrder(Order $order): array
    {
        $payload = is_array($order->request_payload) ? $order->request_payload : [];
        $response = is_array($order->response_payload) ? $order->response_payload : [];
        $passengers = $payload['passengers']
            ?? $payload['guests']
            ?? $response['passengers']
            ?? $response['guests']
            ?? [];

        return is_array($passengers) ? array_values(array_filter($passengers, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $passenger
     */
    private function resolveLinkedViewer(User $owner, array $passenger): ?User
    {
        $savedPassengerId = isset($passenger['saved_passenger_id'])
            ? trim((string) $passenger['saved_passenger_id'])
            : '';

        if ($savedPassengerId !== '') {
            $saved = SavedPassenger::query()
                ->where('id', $savedPassengerId)
                ->where('user_id', $owner->id)
                ->where('is_self', false)
                ->first();

            if ($saved?->linked_user_id && $this->areCurrentlyLinked((int) $owner->id, (int) $saved->linked_user_id)) {
                return User::query()->find($saved->linked_user_id);
            }
        }

        $linkedUserId = isset($passenger['linked_user_id'])
            ? (int) $passenger['linked_user_id']
            : 0;

        if ($linkedUserId > 0 && $this->areCurrentlyLinked((int) $owner->id, $linkedUserId)) {
            return User::query()->find($linkedUserId);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $passenger
     */
    private function ownedPassengerId(User $owner, array $passenger): ?string
    {
        $savedPassengerId = isset($passenger['saved_passenger_id'])
            ? trim((string) $passenger['saved_passenger_id'])
            : '';

        if ($savedPassengerId === '') {
            return null;
        }

        $exists = SavedPassenger::query()
            ->where('id', $savedPassengerId)
            ->where('user_id', $owner->id)
            ->exists();

        return $exists ? $savedPassengerId : null;
    }

    private function areCurrentlyLinked(int $ownerId, int $otherUserId): bool
    {
        return LinkedAccount::query()
            ->where('user_id', $ownerId)
            ->where('linked_user_id', $otherUserId)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * @param  array<int, mixed>  $passengers
     * @return array<int, mixed>
     */
    private function redactPassengers(array $passengers, User $viewer): array
    {
        return array_map(function (mixed $passenger) use ($viewer): mixed {
            if (! is_array($passenger)) {
                return $passenger;
            }

            $linkedUserId = isset($passenger['linked_user_id']) ? (int) $passenger['linked_user_id'] : 0;

            if ($linkedUserId === (int) $viewer->id) {
                return $passenger;
            }

            unset(
                $passenger['passport_number'],
                $passenger['email'],
                $passenger['phone'],
                $passenger['passport_expiry'],
                $passenger['passport_issue_country'],
            );

            return $passenger;
        }, $passengers);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function notify(User $user, string $code, array $payload, int $orderId): void
    {
        $callback = function () use ($user, $code, $payload, $orderId): void {
            try {
                $this->notificationService->dispatchForEvent(new PassengerActionDue(
                    $user,
                    $code,
                    $payload,
                    'order',
                    $orderId,
                ));
            } catch (Throwable $exception) {
                report($exception);
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);

            return;
        }

        $callback();
    }
}
