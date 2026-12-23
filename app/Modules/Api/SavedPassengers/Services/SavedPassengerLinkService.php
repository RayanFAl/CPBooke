<?php

namespace App\Modules\Api\SavedPassengers\Services;

use App\Models\LinkedAccount;
use App\Models\LinkedAccountRequest;
use App\Models\SavedPassenger;
use App\Models\User;
use App\Modules\Api\LinkedAccounts\Services\LinkedAccountService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavedPassengerLinkService
{
    public function __construct(
        private readonly LinkedAccountService $linkedAccountService,
    ) {
    }

    public function selfPassenger(User $user): ?SavedPassenger
    {
        return SavedPassenger::query()
            ->where('user_id', $user->id)
            ->where('is_self', true)
            ->first();
    }

    /**
     * @param  Collection<int, SavedPassenger>|iterable<int, SavedPassenger>  $passengers
     */
    public function attachLinkState(User $owner, iterable $passengers): void
    {
        $items = Collection::make($passengers);

        if ($items->isEmpty()) {
            return;
        }

        $linkedUserIds = LinkedAccount::query()
            ->where('user_id', $owner->id)
            ->where('is_active', true)
            ->pluck('linked_user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $pendingToUserIds = LinkedAccountRequest::query()
            ->where('from_user_id', $owner->id)
            ->where('status', LinkedAccountRequest::STATUS_PENDING)
            ->pluck('to_user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($items as $passenger) {
            if ($passenger->linked_user_id !== null) {
                $passenger->loadMissing('linkedUser');
            }

            $passenger->setAttribute('link_status', $this->resolveLinkStatus(
                $passenger,
                $linkedUserIds,
                $pendingToUserIds,
            ));
        }
    }

    /**
     * @param  list<int>  $linkedUserIds
     * @param  list<int>  $pendingToUserIds
     */
    public function resolveLinkStatus(SavedPassenger $passenger, array $linkedUserIds = [], array $pendingToUserIds = []): ?string
    {
        if ($passenger->is_self) {
            return null;
        }

        $linkedUserId = $passenger->linked_user_id !== null ? (int) $passenger->linked_user_id : null;

        if ($linkedUserId !== null && in_array($linkedUserId, $linkedUserIds, true)) {
            return SavedPassenger::LINK_LINKED;
        }

        $pendingUserId = $passenger->pending_linked_user_id !== null ? (int) $passenger->pending_linked_user_id : null;

        if ($pendingUserId !== null && in_array($pendingUserId, $pendingToUserIds, true)) {
            return SavedPassenger::LINK_PENDING;
        }

        if ($passenger->hasActiveInvite()) {
            return SavedPassenger::LINK_INVITED;
        }

        return SavedPassenger::LINK_SAVED;
    }

    /**
     * @return array{found: bool, passenger?: SavedPassenger, request?: LinkedAccountRequest}
     */
    public function linkPassenger(
        User $owner,
        SavedPassenger $passenger,
        string $identifier,
        string $relationshipType,
        ?string $nickname = null,
    ): array {
        $this->assertLinkablePassenger($owner, $passenger);

        $target = $this->linkedAccountService->searchUser($owner, $identifier);

        if ($target === null) {
            return ['found' => false];
        }

        if ($this->linkedAccountService->areLinked((int) $owner->id, (int) $target->id)) {
            $passenger->forceFill([
                'linked_user_id' => $target->id,
                'pending_linked_user_id' => null,
                'invite_status' => null,
                'invite_token' => null,
                'invite_phone_hash' => null,
                'invite_expires_at' => null,
            ])->save();

            $this->attachLinkState($owner, [$passenger->refresh()]);

            return [
                'found' => true,
                'passenger' => $passenger,
            ];
        }

        if ($this->linkedAccountService->hasPendingRequestBetween((int) $owner->id, (int) $target->id)) {
            $passenger->forceFill([
                'pending_linked_user_id' => $target->id,
            ])->save();

            $this->attachLinkState($owner, [$passenger->refresh()]);

            return [
                'found' => true,
                'passenger' => $passenger,
            ];
        }

        $request = $this->linkedAccountService->createRequestForUser(
            $owner,
            $target,
            $relationshipType,
            $nickname,
        );

        $passenger->forceFill([
            'pending_linked_user_id' => $target->id,
            'invite_status' => null,
            'invite_token' => null,
            'invite_phone_hash' => null,
            'invite_expires_at' => null,
        ])->save();

        $this->attachLinkState($owner, [$passenger->refresh()]);

        return [
            'found' => true,
            'passenger' => $passenger,
            'request' => $request,
        ];
    }

    /**
     * @return array{invite_status: string, invite_url: string, expires_at: string}
     */
    public function invitePassenger(User $owner, SavedPassenger $passenger, string $phone): array
    {
        $this->assertLinkablePassenger($owner, $passenger);

        $normalizedPhone = trim($phone);

        if ($normalizedPhone === '') {
            throw ValidationException::withMessages([
                'phone' => ['A phone number is required to send an invite.'],
            ]);
        }

        $existing = $this->linkedAccountService->resolveUserByIdentifier($normalizedPhone);

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'phone' => ['This phone already has a Booke account. Send a link request instead.'],
            ]);
        }

        $expiresAt = now()->addDays(SavedPassenger::INVITE_TTL_DAYS);
        $token = Str::lower(Str::random(40));

        $passenger->forceFill([
            'invite_status' => SavedPassenger::LINK_INVITED,
            'invite_token' => $token,
            'invite_phone_hash' => SavedPassenger::hashPhone($normalizedPhone),
            'invite_expires_at' => $expiresAt,
            'phone' => $passenger->phone ?: $normalizedPhone,
        ])->save();

        return [
            'invite_status' => SavedPassenger::LINK_INVITED,
            'invite_url' => rtrim((string) config('app.url'), '/').'/invite/'.$token,
            'expires_at' => $expiresAt->clone()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    public function attachInvitesForNewUser(User $user): void
    {
        $phoneHash = SavedPassenger::hashPhone($user->phone);

        if ($phoneHash === null) {
            return;
        }

        $passengers = SavedPassenger::query()
            ->where('invite_status', SavedPassenger::LINK_INVITED)
            ->where('invite_phone_hash', $phoneHash)
            ->where('invite_expires_at', '>', now())
            ->where('user_id', '!=', $user->id)
            ->get();

        foreach ($passengers as $passenger) {
            $owner = $passenger->user;

            if (! $owner instanceof User) {
                continue;
            }

            if ($this->linkedAccountService->areLinked((int) $owner->id, (int) $user->id)) {
                $passenger->forceFill([
                    'linked_user_id' => $user->id,
                    'pending_linked_user_id' => null,
                    'invite_status' => null,
                    'invite_token' => null,
                    'invite_phone_hash' => null,
                    'invite_expires_at' => null,
                ])->save();

                continue;
            }

            if (! $this->linkedAccountService->hasPendingRequestBetween((int) $owner->id, (int) $user->id)) {
                try {
                    $this->linkedAccountService->createRequestForUser(
                        $owner,
                        $user,
                        LinkedAccount::RELATIONSHIP_OTHER,
                        trim($passenger->first_name.' '.$passenger->last_name) ?: null,
                    );
                } catch (ValidationException) {
                    // Keep the saved passenger invited if a request cannot be created.
                    continue;
                }
            }

            $passenger->forceFill([
                'pending_linked_user_id' => $user->id,
                'invite_status' => null,
                'invite_token' => null,
                'invite_phone_hash' => null,
                'invite_expires_at' => null,
            ])->save();
        }
    }

    public function markLinked(int $fromUserId, int $toUserId): void
    {
        SavedPassenger::query()
            ->where('user_id', $fromUserId)
            ->where('is_self', false)
            ->where('pending_linked_user_id', $toUserId)
            ->update([
                'linked_user_id' => $toUserId,
                'pending_linked_user_id' => null,
                'invite_status' => null,
                'invite_token' => null,
                'invite_phone_hash' => null,
                'invite_expires_at' => null,
            ]);

        SavedPassenger::query()
            ->where('user_id', $toUserId)
            ->where('is_self', false)
            ->where('pending_linked_user_id', $fromUserId)
            ->update([
                'linked_user_id' => $fromUserId,
                'pending_linked_user_id' => null,
                'invite_status' => null,
                'invite_token' => null,
                'invite_phone_hash' => null,
                'invite_expires_at' => null,
            ]);
    }

    public function clearPending(int $fromUserId, int $toUserId): void
    {
        SavedPassenger::query()
            ->where(function ($query) use ($fromUserId, $toUserId): void {
                $query->where('user_id', $fromUserId)->where('pending_linked_user_id', $toUserId);
            })
            ->orWhere(function ($query) use ($fromUserId, $toUserId): void {
                $query->where('user_id', $toUserId)->where('pending_linked_user_id', $fromUserId);
            })
            ->update([
                'pending_linked_user_id' => null,
            ]);
    }

    public function clearLinkedUsers(int $userId, int $otherUserId): void
    {
        SavedPassenger::query()
            ->where(function ($query) use ($userId, $otherUserId): void {
                $query->where('user_id', $userId)->where('linked_user_id', $otherUserId);
            })
            ->orWhere(function ($query) use ($userId, $otherUserId): void {
                $query->where('user_id', $otherUserId)->where('linked_user_id', $userId);
            })
            ->update([
                'linked_user_id' => null,
                'pending_linked_user_id' => null,
            ]);
    }

    public function findInviteByToken(string $token): ?SavedPassenger
    {
        return SavedPassenger::query()
            ->where('invite_token', $token)
            ->where('invite_status', SavedPassenger::LINK_INVITED)
            ->first();
    }

    private function assertLinkablePassenger(User $owner, SavedPassenger $passenger): void
    {
        if ((int) $passenger->user_id !== (int) $owner->id) {
            abort(403, 'You are not allowed to manage this passenger.');
        }

        if ($passenger->is_self) {
            throw ValidationException::withMessages([
                'passenger' => ['Your own passport cannot be linked or invited.'],
            ]);
        }
    }
}
