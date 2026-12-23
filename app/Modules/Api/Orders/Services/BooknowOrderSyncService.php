<?php

namespace App\Modules\Api\Orders\Services;

use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use App\Modules\Admin\ProviderWallets\Services\ProviderWalletService;
use App\Modules\Api\DTO\SyncBooknowOrderDTO;
use App\Modules\CustomerWallets\Services\CustomerWalletService;
use App\Modules\Orders\Events\FlightStatusUpdated as FlightStatusUpdatedEvent;
use App\Modules\Orders\Events\HotelStatusUpdated as HotelStatusUpdatedEvent;
use App\Modules\Orders\Events\OrderCancelled as OrderCancelledEvent;
use App\Modules\Orders\Events\OrderConfirmed as OrderConfirmedEvent;
use App\Modules\Orders\Events\OrderCreated as OrderCreatedEvent;
use App\Modules\Orders\Events\PaymentFailed as PaymentFailedEvent;
use App\Modules\Orders\Services\OrderCostService;
use App\Modules\ProviderHealth\Services\ProviderApiEventRecorder;
use App\Modules\Providers\Services\ProviderApiLogService;
use App\Modules\Wallets\Services\WalletService;
use App\Support\Logging\RequestCorrelation;
use App\Support\Orders\BooknowOrderStatusMapper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BooknowOrderSyncService
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly ProviderWalletService $providerWalletService,
        private readonly CustomerWalletService $customerWalletService,
        private readonly WalletService $walletService,
        private readonly OrderCostService $orderCostService,
        private readonly ProviderApiEventRecorder $apiEventRecorder,
        private readonly ProviderApiLogService $providerApiLogService,
        private readonly RequestCorrelation $correlation,
        private readonly OrderShareService $orderShareService,
    ) {}

    /**
     * Idempotent upsert keyed by provider booking id. Customer is always taken from the auth token.
     *
     * @return array{order: Order, created: bool}
     */
    public function upsert(User $authenticatedUser, SyncBooknowOrderDTO $data): array
    {
        return $this->upsertInternal($data, $this->resolveCustomerFromToken($authenticatedUser));
    }

    /**
     * Staff-assisted sync: persist a provider booking against an explicit customer account.
     *
     * @return array{order: Order, created: bool}
     */
    public function upsertForCustomer(User $customer, SyncBooknowOrderDTO $data): array
    {
        if (! $customer->isCustomerAccount()) {
            throw new AuthorizationException('Only customer accounts can receive synced booking orders.');
        }

        return $this->upsertInternal($data, $customer);
    }

    /**
     * @return array{order: Order, created: bool}
     */
    private function upsertInternal(SyncBooknowOrderDTO $data, User $customer): array
    {
        $started = microtime(true);
        $provider = $this->resolveProvider($data);
        $correlationId = $this->buildCorrelationId($data->externalBookingId());

        try {
            $result = $this->upsertOrder($customer, $data, $provider);
            $latencyMs = (int) max(0, round((microtime(true) - $started) * 1000));
            $this->apiEventRecorder->recordSyncSuccess($provider, $latencyMs, $result['order']->id);
            $this->providerApiLogService->record(
                provider: $provider,
                endpointKey: $this->syncEndpointKey($data),
                statusCode: 200,
                success: true,
                responseTimeMs: $latencyMs,
                requestBody: $data->rawPayload,
                responseBody: is_array($result['order']->response_payload) ? $result['order']->response_payload : null,
                correlationId: $correlationId,
                referenceType: 'order',
                referenceId: (string) $result['order']->id,
                context: [
                    'provider_key' => $provider->key,
                    'product_type' => $data->productType,
                    'booking_id' => $data->externalBookingId(),
                ],
            );

            return $result;
        } catch (Throwable $exception) {
            $latencyMs = (int) max(0, round((microtime(true) - $started) * 1000));
            $this->apiEventRecorder->recordSyncFailure($provider, $latencyMs, $exception);
            $this->providerApiLogService->record(
                provider: $provider,
                endpointKey: $this->syncEndpointKey($data),
                statusCode: null,
                success: false,
                responseTimeMs: $latencyMs,
                requestBody: $data->rawPayload,
                responseBody: null,
                errorMessage: $exception->getMessage(),
                correlationId: $correlationId,
                referenceType: 'booking',
                referenceId: $data->externalBookingId(),
                context: [
                    'provider_key' => $provider->key,
                    'product_type' => $data->productType,
                    'booking_id' => $data->externalBookingId(),
                ],
            );

            throw $exception;
        }
    }

    private function resolveProvider(SyncBooknowOrderDTO $data): Provider
    {
        $key = $data->providerKey();

        $label = match ($key) {
            Provider::KEY_BOOKNOW_ESIM, 'booknow_esim' => 'BookNow eSIM',
            Provider::KEY_BOOKNOW_INSURANCE, 'booknow_insurance' => 'BookNow Insurance',
            Provider::KEY_BOOKNOW_HOTELS, 'booknow_hotels' => 'BookNow Hotels',
            Provider::KEY_BOOKNOW, 'booknow' => 'BookNow',
            default => $data->providerName(),
        };

        return $this->walletService->findOrCreateProviderByKey($key, $label);
    }

    /**
     * @return array{order: Order, created: bool}
     */
    private function upsertOrder(User $customer, SyncBooknowOrderDTO $data, Provider $provider): array
    {
        $bookingId = $data->externalBookingId();

        if ($bookingId === '') {
            throw ValidationException::withMessages([
                'provider_booking.booking_id' => 'The provider booking id is required for sync.',
            ]);
        }

        return DB::transaction(function () use ($customer, $data, $bookingId, $provider): array {
            $order = Order::query()->firstOrNew([
                'external_booking_id' => $bookingId,
            ]);

            $created = ! $order->exists;
            $previousStatus = $order->exists ? $order->status : null;
            $previousDetails = $order->exists && is_array($order->details) ? $order->details : [];

            if ($order->exists) {
                $this->assertSameCustomer($order, $customer);
            }

            $mapped = $this->mapOrderAttributes($data);
            $wantsCustomerWalletPayment = $this->wantsCustomerWalletPayment($data);

            // Do not trust client "paid" for wallet until customer balance is collected.
            if ($wantsCustomerWalletPayment && ($data->payment['status'] ?? null) === 'paid') {
                $mapped['payment_status'] = Order::PAYMENT_STATUS_UNPAID;
            }

            if ($order->exists) {
                unset($mapped['booking_reference']);
            } else {
                $mapped['booking_reference'] = null;
            }

            $order->fill([
                'customer_id' => $customer->id,
                ...$mapped,
            ]);

            $order->save();

            if ($created) {
                $order = $this->orderService->assignCpbookeOrderNumber($order);
            }

            $order = $this->refreshResponsePayload($order, $data);

            $order = $this->orderCostService->apply($order, $provider, [
                'commission_amount' => $data->commissionAmount,
                'base_amount' => $data->baseAmount,
            ]);

            if ($wantsCustomerWalletPayment && ($data->payment['status'] ?? null) === 'paid') {
                $this->customerWalletService->payForOrder($order->fresh(), $customer);
                $order = $order->fresh();
            }

            if ($created) {
                if (
                    $order->payment_status === Order::PAYMENT_STATUS_PAID
                    && $order->payment_method !== Order::PAYMENT_METHOD_WALLET
                ) {
                    $this->orderService->recordFinancialTransactionOnce(
                        $order,
                        FinancialTransaction::TYPE_PAYMENT,
                        FinancialTransaction::SOURCE_ORDER_CREATION,
                    );
                }

                $this->dispatchAfterCommit(fn () => event(new OrderCreatedEvent($order->fresh()->load('customer'))));
            }

            if ($order->payment_status === Order::PAYMENT_STATUS_PAID) {
                $this->providerWalletService->debitPaidOrder($order, $provider);
            }

            if (
                in_array($order->status, [Order::STATUS_CONFIRMED, Order::STATUS_TICKETED], true)
                && ! in_array($previousStatus, [Order::STATUS_CONFIRMED, Order::STATUS_TICKETED, Order::STATUS_COMPLETED], true)
            ) {
                $this->dispatchAfterCommit(fn () => event(new OrderConfirmedEvent($order->fresh()->load('customer'))));
            }

            if (
                $order->status === Order::STATUS_FAILED
                && $previousStatus !== Order::STATUS_FAILED
            ) {
                $reason = $order->error_message ?: 'Payment or booking failed.';
                $this->dispatchAfterCommit(fn () => event(new PaymentFailedEvent($order->fresh()->load('customer'), $reason)));
            }

            if (
                $order->status === Order::STATUS_CANCELLED
                && $previousStatus !== Order::STATUS_CANCELLED
            ) {
                $this->dispatchAfterCommit(fn () => event(new OrderCancelledEvent(
                    $order->fresh()->load('customer'),
                    OrderCancelledEvent::SOURCE_AIRLINE,
                    $order->error_message,
                )));
            }

            if (
                ! $created
                && $order->service_type === Order::SERVICE_TYPE_FLIGHT
                && $order->status !== Order::STATUS_CANCELLED
                && in_array($order->status, [Order::STATUS_CONFIRMED, Order::STATUS_TICKETED, Order::STATUS_COMPLETED], true)
            ) {
                $flightChanges = $this->detectFlightDetailChanges($previousDetails, is_array($order->details) ? $order->details : []);

                if ($flightChanges !== []) {
                    $summary = $this->summarizeFlightChanges($flightChanges);
                    $this->dispatchAfterCommit(fn () => event(new FlightStatusUpdatedEvent(
                        $order->fresh()->load('customer'),
                        $flightChanges,
                        $summary,
                    )));
                }
            }

            if (
                ! $created
                && $order->service_type === Order::SERVICE_TYPE_HOTEL
                && $order->status !== Order::STATUS_CANCELLED
                && in_array($order->status, [Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED], true)
            ) {
                $hotelChanges = $this->detectHotelDetailChanges($previousDetails, is_array($order->details) ? $order->details : []);

                if ($hotelChanges !== []) {
                    $this->dispatchAfterCommit(fn () => event(new HotelStatusUpdatedEvent(
                        $order->fresh()->load('customer'),
                        $hotelChanges,
                        'Your hotel booking was updated.',
                    )));
                }
            }

            $order = $order->refresh()->load('customer');
            $this->orderShareService->syncShares($order, $customer);
            $this->orderShareService->notifySharedPassengersOfStatusChange($order, $previousStatus);

            return [
                'order' => $order,
                'created' => $created,
            ];
        });
    }

    private function resolveCustomerFromToken(User $authenticatedUser): User
    {
        if (! $authenticatedUser->isCustomerAccount()) {
            throw new AuthorizationException('Only customer accounts can sync booking orders.');
        }

        return $authenticatedUser;
    }

    private function wantsCustomerWalletPayment(SyncBooknowOrderDTO $data): bool
    {
        $method = strtolower(trim((string) ($data->payment['method'] ?? '')));

        return in_array($method, ['wallet', 'customer_wallet'], true);
    }

    private function assertSameCustomer(Order $existing, User $customer): void
    {
        if ((int) $existing->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'provider_booking.booking_id' => 'This booking is already linked to another customer.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrderAttributes(SyncBooknowOrderDTO $data): array
    {
        [$status, $paymentStatus] = $this->mapStatuses($data);

        return [
            'source' => $data->source,
            'provider_name' => $data->providerName(),
            'external_booking_id' => $data->externalBookingId(),
            'status' => $status,
            'payment_status' => $paymentStatus,
            'service_type' => $this->mapServiceType($data->productType),
            'currency' => $data->currency,
            'total_amount' => $data->grandTotal,
            'base_amount' => $data->baseAmount,
            'tax_amount' => $data->taxAmount,
            'details' => $this->buildDetailsSummary($data),
            'request_payload' => $data->rawPayload,
            'response_payload' => $this->buildResponsePayload($data),
            'error_message' => in_array($status, [Order::STATUS_FAILED], true) ? 'Booking or payment failed.' : null,
            'internal_notes' => $data->notes,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function mapStatuses(SyncBooknowOrderDTO $data): array
    {
        $paymentStatus = match ($data->payment['status'] ?? null) {
            'paid' => Order::PAYMENT_STATUS_PAID,
            'refunded' => Order::PAYMENT_STATUS_REFUNDED,
            'partially_refunded' => Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            default => Order::PAYMENT_STATUS_UNPAID,
        };

        $status = BooknowOrderStatusMapper::toInternal($data->status);

        if ($paymentStatus === Order::PAYMENT_STATUS_PAID && $status === Order::STATUS_PENDING_PAYMENT) {
            $status = Order::STATUS_CONFIRMED;
        }

        return [$status, $paymentStatus];
    }

    private function mapServiceType(string $productType): string
    {
        return match ($productType) {
            'hotel' => Order::SERVICE_TYPE_HOTEL,
            'insurance' => Order::SERVICE_TYPE_INSURANCE,
            'esim' => Order::SERVICE_TYPE_ESIM,
            default => Order::SERVICE_TYPE_FLIGHT,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDetailsSummary(SyncBooknowOrderDTO $data): array
    {
        if ($data->productType === 'esim') {
            return $this->buildEsimDetailsSummary($data);
        }

        if ($data->productType === 'insurance') {
            return $this->buildInsuranceDetailsSummary($data);
        }

        if ($data->productType === 'hotel') {
            return $this->buildHotelDetailsSummary($data);
        }

        if ($data->isBundle()) {
            return $this->buildBundleDetailsSummary($data);
        }

        $firstItem = $data->items[0] ?? [];
        $itemDetails = is_array($firstItem['item_details'] ?? null) ? $firstItem['item_details'] : [];
        $firstSegment = is_array($itemDetails['segments'][0] ?? null) ? $itemDetails['segments'][0] : [];
        $flightData = is_array($data->bookingFlightData) ? $data->bookingFlightData : [];
        $flightSegments = is_array($flightData['segments'] ?? null) ? $flightData['segments'] : [];
        $firstFlightSegment = is_array($flightSegments[0] ?? null) ? $flightSegments[0] : [];
        $firstPassenger = $data->passengers[0] ?? [];

        return [
            'provider_status' => $data->status,
            'pnr' => $data->pnr() ?? ($itemDetails['pnr'] ?? null),
            'airline' => $itemDetails['airline_name'] ?? $data->providerName(),
            'airline_code' => $itemDetails['airline_code'] ?? null,
            'passenger_name' => trim(($firstPassenger['first_name'] ?? '').' '.($firstPassenger['last_name'] ?? '')),
            'origin' => $firstSegment['departure_airport']
                ?? $firstFlightSegment['departure_airport']
                ?? ($flightData['departure_airport'] ?? null),
            'destination' => $firstSegment['arrival_airport']
                ?? $firstFlightSegment['arrival_airport']
                ?? ($flightData['arrival_airport'] ?? null),
            'departure_time' => $firstSegment['departure_time']
                ?? $firstFlightSegment['departure_time']
                ?? ($flightData['departure_time'] ?? null),
            'product_subtype' => $firstItem['product_subtype'] ?? null,
            'baggage' => $itemDetails['baggage']
                ?? ($flightData['baggage'] ?? null)
                ?? ($firstSegment['baggage'] ?? null)
                ?? ($firstFlightSegment['baggage'] ?? null),
            'fare_rules' => $itemDetails['fare_rules']
                ?? ($itemDetails['rules'] ?? null)
                ?? ($flightData['fare_rules'] ?? null)
                ?? ($flightData['rules'] ?? null),
            'contact' => $data->contact,
            'payment' => $data->payment,
            'metadata' => $data->metadata,
            'provider_order_number' => $data->orderNumber(),
            'booking_flight_data' => $data->bookingFlightData,
            'segments' => $itemDetails['segments'] ?? $flightSegments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBundleDetailsSummary(SyncBooknowOrderDTO $data): array
    {
        $flightItem = $this->firstItemOfType($data->items, 'flight') ?? ($data->items[0] ?? []);
        $flightDetails = is_array($flightItem['item_details'] ?? null) ? $flightItem['item_details'] : [];
        $firstSegment = is_array($flightDetails['segments'][0] ?? null) ? $flightDetails['segments'][0] : [];
        $flightData = is_array($data->bookingFlightData) ? $data->bookingFlightData : [];
        $flightSegments = is_array($flightData['segments'] ?? null) ? $flightData['segments'] : [];
        $firstFlightSegment = is_array($flightSegments[0] ?? null) ? $flightSegments[0] : [];
        $firstPassenger = $data->passengers[0] ?? [];

        $esimItems = $this->itemsOfType($data->items, 'esim');
        $insuranceItems = $this->itemsOfType($data->items, 'insurance');

        return [
            'provider_status' => $data->status,
            'bundle' => true,
            'pnr' => $data->pnr() ?? ($flightDetails['pnr'] ?? null),
            'airline' => $flightDetails['airline_name'] ?? $data->providerName(),
            'airline_code' => $flightDetails['airline_code'] ?? null,
            'passenger_name' => trim(($firstPassenger['first_name'] ?? '').' '.($firstPassenger['last_name'] ?? '')),
            'origin' => $firstSegment['departure_airport']
                ?? $firstFlightSegment['departure_airport']
                ?? ($flightData['departure_airport'] ?? null),
            'destination' => $firstSegment['arrival_airport']
                ?? $firstFlightSegment['arrival_airport']
                ?? ($flightData['arrival_airport'] ?? null),
            'departure_time' => $firstSegment['departure_time']
                ?? $firstFlightSegment['departure_time']
                ?? ($flightData['departure_time'] ?? null),
            'product_subtype' => $flightItem['product_subtype'] ?? null,
            'baggage' => $flightDetails['baggage']
                ?? ($flightData['baggage'] ?? null)
                ?? ($firstSegment['baggage'] ?? null)
                ?? ($firstFlightSegment['baggage'] ?? null),
            'fare_rules' => $flightDetails['fare_rules']
                ?? ($flightDetails['rules'] ?? null)
                ?? ($flightData['fare_rules'] ?? null)
                ?? ($flightData['rules'] ?? null),
            'flight_item_id' => isset($flightDetails['item_id']) ? (string) $flightDetails['item_id'] : null,
            'seats' => $flightDetails['seats'] ?? null,
            'has_esim' => $esimItems !== [],
            'has_insurance' => $insuranceItems !== [],
            'esims' => array_map(fn (array $item): array => $this->summarizeEsimItem($item), $esimItems),
            'insurances' => array_map(fn (array $item): array => $this->summarizeInsuranceItem($item), $insuranceItems),
            'contact' => $data->contact,
            'payment' => $data->payment,
            'metadata' => $data->metadata,
            'provider_order_number' => $data->orderNumber(),
            'booking_flight_data' => $data->bookingFlightData,
            'segments' => $flightDetails['segments'] ?? $flightSegments,
            'items' => $data->items,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function itemsOfType(array $items, string $type): array
    {
        return array_values(array_filter(
            $items,
            static fn ($item): bool => is_array($item) && strtolower((string) ($item['type'] ?? '')) === $type,
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>|null
     */
    private function firstItemOfType(array $items, string $type): ?array
    {
        foreach ($items as $item) {
            if (is_array($item) && strtolower((string) ($item['type'] ?? '')) === $type) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function summarizeEsimItem(array $item): array
    {
        $details = is_array($item['item_details'] ?? null) ? $item['item_details'] : [];

        return [
            'title' => $item['title'] ?? null,
            'quantity' => $item['quantity'] ?? 1,
            'unit_price' => $item['unit_price'] ?? null,
            'total' => $item['total'] ?? null,
            'currency' => $item['currency'] ?? null,
            'item_id' => isset($details['item_id']) ? (string) $details['item_id'] : null,
            'booking_uuid' => isset($details['booking_uuid']) ? (string) $details['booking_uuid'] : null,
            'country' => $details['country'] ?? null,
            'data' => $details['data'] ?? null,
            'validity_days' => $details['validity_days'] ?? null,
            'iccid' => $details['iccid'] ?? null,
            'activation_code' => $details['activation_code'] ?? null,
            'qr' => $details['qr'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function summarizeInsuranceItem(array $item): array
    {
        $details = is_array($item['item_details'] ?? null) ? $item['item_details'] : [];

        return [
            'title' => $item['title'] ?? null,
            'product_subtype' => $item['product_subtype'] ?? null,
            'quantity' => $item['quantity'] ?? 1,
            'unit_price' => $item['unit_price'] ?? null,
            'total' => $item['total'] ?? null,
            'currency' => $item['currency'] ?? null,
            'item_id' => isset($details['item_id']) ? (string) $details['item_id'] : null,
            'order_id' => isset($details['order_id']) ? (string) $details['order_id'] : null,
            'provider' => $details['provider'] ?? null,
            'ticket_number' => $details['ticket_number'] ?? null,
            'report_reference' => $details['report_reference'] ?? null,
            'zone_id' => $details['zone_id'] ?? null,
            'zone_name' => $details['zone_name'] ?? null,
            'duration_id' => $details['duration_id'] ?? null,
            'duration_label' => $details['duration_label'] ?? null,
            'policy_date_from' => $details['policy_date_from'] ?? null,
            'policy_date_to' => $details['policy_date_to'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEsimDetailsSummary(SyncBooknowOrderDTO $data): array
    {
        $firstItem = $data->items[0] ?? [];
        $itemDetails = is_array($firstItem['item_details'] ?? null) ? $firstItem['item_details'] : [];

        return [
            'provider_status' => $data->status,
            'product_type' => 'esim',
            'title' => $firstItem['title'] ?? null,
            'quantity' => $firstItem['quantity'] ?? 1,
            'country' => $itemDetails['country'] ?? null,
            'data' => $itemDetails['data'] ?? null,
            'validity_days' => $itemDetails['validity_days'] ?? null,
            'iccid' => $itemDetails['iccid'] ?? null,
            'activation_code' => $itemDetails['activation_code'] ?? null,
            'qr' => $itemDetails['qr'] ?? null,
            'contact' => $data->contact,
            'payment' => $data->payment,
            'metadata' => $data->metadata,
            'provider_order_number' => $data->orderNumber(),
            'items' => $data->items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInsuranceDetailsSummary(SyncBooknowOrderDTO $data): array
    {
        $firstItem = $data->items[0] ?? [];
        $itemDetails = is_array($firstItem['item_details'] ?? null) ? $firstItem['item_details'] : [];

        return [
            'provider_status' => $data->status,
            'product_type' => 'insurance',
            'product_subtype' => $firstItem['product_subtype'] ?? null,
            'title' => $firstItem['title'] ?? null,
            'quantity' => $firstItem['quantity'] ?? 1,
            'item_id' => isset($itemDetails['item_id']) ? (string) $itemDetails['item_id'] : null,
            'provider' => $itemDetails['provider'] ?? null,
            'ticket_number' => $itemDetails['ticket_number'] ?? null,
            'report_reference' => $itemDetails['report_reference'] ?? null,
            'zone_id' => $itemDetails['zone_id'] ?? null,
            'zone_name' => $itemDetails['zone_name'] ?? null,
            'duration_id' => $itemDetails['duration_id'] ?? null,
            'duration_label' => $itemDetails['duration_label'] ?? null,
            'policy_date_from' => $itemDetails['policy_date_from'] ?? null,
            'policy_date_to' => $itemDetails['policy_date_to'] ?? null,
            'contact' => $data->contact,
            'payment' => $data->payment,
            'metadata' => $data->metadata,
            'provider_order_number' => $data->orderNumber(),
            'items' => $data->items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHotelDetailsSummary(SyncBooknowOrderDTO $data): array
    {
        $firstItem = $data->items[0] ?? [];
        $itemDetails = is_array($firstItem['item_details'] ?? null) ? $firstItem['item_details'] : [];
        $guests = $data->rawPayload['guests'] ?? $data->passengers;

        return [
            'provider_status' => $data->status,
            'product_type' => 'hotel',
            'title' => $firstItem['title'] ?? ($itemDetails['hotel_name'] ?? null),
            'quantity' => $firstItem['quantity'] ?? 1,
            'hotel_id' => isset($itemDetails['hotel_id']) ? (string) $itemDetails['hotel_id'] : null,
            'hotel_name' => $itemDetails['hotel_name'] ?? null,
            'city_id' => isset($itemDetails['city_id']) ? (string) $itemDetails['city_id'] : null,
            'city_name' => $itemDetails['city_name'] ?? null,
            'country' => $itemDetails['country'] ?? null,
            'source' => $itemDetails['source'] ?? null,
            'offer_id' => isset($itemDetails['offer_id']) ? (string) $itemDetails['offer_id'] : null,
            'room_name' => $itemDetails['room_name'] ?? null,
            'room_type' => $itemDetails['room_type'] ?? null,
            'board' => $itemDetails['board'] ?? null,
            'check_in' => $itemDetails['check_in'] ?? null,
            'check_out' => $itemDetails['check_out'] ?? null,
            'nights' => $itemDetails['nights'] ?? null,
            'rooms' => $itemDetails['rooms'] ?? null,
            'adults' => $itemDetails['adults'] ?? null,
            'children' => $itemDetails['children'] ?? null,
            'guests_count' => $itemDetails['guests_count'] ?? null,
            'stars' => $itemDetails['stars'] ?? null,
            'address' => $itemDetails['address'] ?? null,
            'image_url' => $itemDetails['image_url'] ?? null,
            'guests' => is_array($guests) ? $guests : [],
            'contact' => $data->contact,
            'payment' => $data->payment,
            'metadata' => $data->metadata,
            'provider_order_number' => $data->orderNumber(),
            'booking_reference' => $data->providerBooking['booking_reference'] ?? $data->orderNumber(),
            'items' => $data->items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponsePayload(SyncBooknowOrderDTO $data): array
    {
        $guests = $data->rawPayload['guests'] ?? $data->passengers;

        return [
            'id' => $data->externalBookingId(),
            'number' => null,
            'provider_order_number' => $data->orderNumber(),
            'status' => $data->status,
            'internal_status' => BooknowOrderStatusMapper::toInternal($data->status),
            'grand_total' => $data->grandTotal,
            'currency' => $data->currency,
            'contact' => $data->contact,
            'guests' => is_array($guests) ? $guests : [],
            'passengers' => $data->passengers,
            'items' => $data->items,
            'payment' => $data->payment,
            'provider_booking' => [
                'booking_id' => $data->externalBookingId(),
                'provider' => $data->providerName(),
                'order_id' => isset($data->providerBooking['order_id'])
                    ? (string) $data->providerBooking['order_id']
                    : null,
                'order_number' => $data->orderNumber(),
                'booking_reference' => $data->providerBooking['booking_reference'] ?? $data->orderNumber(),
            ],
            'booking_flight_data' => $data->bookingFlightData,
            'metadata' => $data->metadata,
        ];
    }

    private function refreshResponsePayload(Order $order, SyncBooknowOrderDTO $data): Order
    {
        $responsePayload = $this->buildResponsePayload($data);
        $responsePayload['number'] = $order->booking_reference;
        $responsePayload['internal_status'] = $order->status;

        $order->forceFill([
            'response_payload' => $responsePayload,
        ])->save();

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $current
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function detectFlightDetailChanges(array $previous, array $current): array
    {
        $keys = [
            'departure_time', 'arrival_time', 'origin', 'destination', 'pnr',
            'gate', 'terminal', 'seat', 'cabin_class', 'class', 'flight_number',
            'flight_status', 'status', 'boarding_status', 'boarding_pass_url',
        ];
        $notifyOnFirstFill = ['gate', 'terminal', 'seat', 'boarding_status', 'boarding_pass_url'];
        $changes = [];

        foreach ($keys as $key) {
            $from = $previous[$key] ?? null;
            $to = $current[$key] ?? null;

            if ($from === $to) {
                continue;
            }

            if ($from === null && $to === null) {
                continue;
            }

            // Ignore first-time population except operational fields the traveler must act on.
            if (($from === null || $from === '') && $to !== null && $to !== '' && ! in_array($key, $notifyOnFirstFill, true)) {
                continue;
            }

            $changes[$key] = ['from' => $from, 'to' => $to];
        }

        return $changes;
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function summarizeFlightChanges(array $changes): string
    {
        if (isset($changes['departure_time'])) {
            return 'Your departure time was updated.';
        }

        if (isset($changes['gate'])) {
            return 'Your gate information was updated.';
        }

        if (isset($changes['seat'])) {
            return 'Your seat was updated.';
        }

        if (isset($changes['boarding_status'])) {
            return 'Boarding status was updated.';
        }

        if (isset($changes['boarding_pass_url'])) {
            return 'Your boarding pass is ready.';
        }

        if (isset($changes['flight_status']) || isset($changes['status'])) {
            return 'Your flight status was updated.';
        }

        if (isset($changes['origin']) || isset($changes['destination'])) {
            return 'Your flight route was updated.';
        }

        return 'There is an update on your flight.';
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $current
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function detectHotelDetailChanges(array $previous, array $current): array
    {
        $keys = ['check_in', 'check_out', 'hotel_name', 'room_name', 'board', 'cancellation_deadline'];
        $changes = [];

        foreach ($keys as $key) {
            $from = $previous[$key] ?? data_get($previous, 'item_details.'.$key);
            $to = $current[$key] ?? data_get($current, 'item_details.'.$key);

            if ($from === $to || (($from === null || $from === '') && $to !== null && $to !== '')) {
                continue;
            }

            $changes[$key] = ['from' => $from, 'to' => $to];
        }

        return $changes;
    }

    private function dispatchAfterCommit(callable $callback): void
    {
        DB::afterCommit($callback);
    }

    private function syncEndpointKey(SyncBooknowOrderDTO $data): string
    {
        if ($data->isBundle()) {
            return 'sync.bundle';
        }

        return match ($data->productType) {
            'hotel' => 'sync.hotel',
            'insurance' => 'sync.insurance',
            'esim' => 'sync.esim',
            default => 'sync.flight',
        };
    }

    private function buildCorrelationId(string $seed): string
    {
        $fromRequest = $this->correlation->current();
        if ($fromRequest !== null) {
            return $fromRequest;
        }

        // Background / non-HTTP fallback — unique per sync; does not imply a link to flight search.
        $prefix = strtoupper(Str::substr(preg_replace('/[^A-Za-z0-9]+/', '', $seed) ?: 'SYNC', 0, 6));

        return 'CP-'.$prefix.'-'.strtoupper(Str::random(5));
    }
}
