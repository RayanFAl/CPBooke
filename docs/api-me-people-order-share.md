# Me, people, and shared orders

Base: `/api/v1`  
Auth: Sanctum Bearer.

Responses keep the Booke envelope: `{ success, message, data, meta }`.

`customer_id` is a unique 4-digit public ID (`1000`–`9999`), also returned on `GET /users/profile`. It is not the sequential `users.id`.

`user_id` / `linked_user_id` remain the internal account id. Use `customer_id` for display and search. Use `user_id` when syncing an order passenger (`linked_user_id`).

## Self passport

| Method | Path | Purpose |
|---|---|---|
| GET | `/me/passenger` | Own passport. `404` if not saved yet. |
| PUT | `/me/passenger` | Create or update the single self record (`is_self: true`). |
| GET/POST/DELETE | `/me/passenger/passport-image` | Same image flow as saved passengers. |

The self record cannot be linked, invited, or deleted from `/saved-passengers`.

## Saved passengers

`GET /saved-passengers` includes:

- `is_self`
- `link_status`: `saved` \| `pending` \| `linked` \| `invited` (`null` on the self record)
- `linked_user_id`, `linked_customer_id`
- `invite_status`

## Search

`POST /linked-accounts/search`

```json
{ "identifier": "+2189... or 1842 or name@email" }
```

Found:

```json
{
  "found": true,
  "id": "55",
  "user_id": "55",
  "customer_id": "1842",
  "name": "Ahmed Ali",
  "avatar": null
}
```

Search by number accepts the 4-digit `customer_id` only. The sequential account id is no longer a search key.

Not found: `{ "found": false }` with HTTP 200. Search does not return passport, email, or phone.

## Link and invite

`POST /saved-passengers/{id}/link`

```json
{ "identifier": "+2189... or 1842", "relationship_type": "sibling", "nickname": "أحمد" }
```

`1842` is the other person's 4-digit `customer_id`.

- Account exists → pending request, `link_status = pending`
- Missing account → `{ "found": false }`
- Link completes only after the other party accepts via existing `/linked-accounts/requests/{id}/respond`

`POST /saved-passengers/{id}/invite`

```json
{ "phone": "+2189..." }
```

```json
{
  "invite_status": "invited",
  "invite_url": "https://booke.ly/invite/{token}",
  "expires_at": "2026-12-30T00:00:00Z"
}
```

Registering with the invited phone creates a pending link request. It does not auto-accept.

## Shared orders

Sync passengers may include `saved_passenger_id` and `linked_user_id`.

After the booking is confirmed/ticketed/completed, a currently linked companion sees the same order.

`GET /orders` returns owned orders and orders shared with the viewer.

Each order includes:

- owner: `viewer_role: "owner"`, `shared_with_me: false`
- companion: `viewer_role: "passenger"`, `shared_with_me: true`

Companions can see trip, their ticket, and status. Payment, payment status, and owner contact are omitted.

`GET /orders/{id}` is allowed for the owner or a shared companion. Anyone else gets `403`.

Unlinking stops new shares. Previously shared orders stay readable.

No automatic link or share by phone or passport.

## Notifications

Push + in-app:

- `LINK_REQUEST_RECEIVED`
- `LINK_REQUEST_ACCEPTED`
- `ORDER_SHARED` (opens order details)
- `ORDER_STATUS_CHANGED`
