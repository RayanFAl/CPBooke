<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->as('api.v1.')
    ->group(function (): void {
        require __DIR__.'/api/v1/admin-auth.php';
        require __DIR__.'/api/v1/airports.php';
        require __DIR__.'/api/v1/admin-loyalty.php';
        require __DIR__.'/api/v1/auth.php';
        require __DIR__.'/api/v1/ai.php';
        require __DIR__.'/api/v1/favorites.php';
        require __DIR__.'/api/v1/flights.php';
        require __DIR__.'/api/v1/home.php';
        require __DIR__.'/api/v1/catalog.php';
        require __DIR__.'/api/v1/content.php';
        require __DIR__.'/api/v1/currency.php';
        require __DIR__.'/api/v1/app.php';
        require __DIR__.'/api/v1/loyalty.php';
        require __DIR__.'/api/v1/hotel-reviews.php';
        require __DIR__.'/api/v1/notifications.php';
        require __DIR__.'/api/v1/orders.php';
        require __DIR__.'/api/v1/partner.php';
        require __DIR__.'/api/v1/pricing.php';
        require __DIR__.'/api/v1/me.php';
        require __DIR__.'/api/v1/saved-passengers.php';
        require __DIR__.'/api/v1/saved-vehicles.php';
        require __DIR__.'/api/v1/saved-addresses.php';
        require __DIR__.'/api/v1/shared-flights.php';
        require __DIR__.'/api/v1/linked-accounts.php';
        require __DIR__.'/api/v1/support.php';
        require __DIR__.'/api/v1/user.php';
        require __DIR__.'/api/v1/customer.php';
        require __DIR__.'/api/v1/wallet.php';
    });
