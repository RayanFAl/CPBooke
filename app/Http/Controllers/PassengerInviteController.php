<?php

namespace App\Http\Controllers;

use App\Modules\Api\SavedPassengers\Services\SavedPassengerLinkService;
use Illuminate\Http\Response;

class PassengerInviteController extends Controller
{
    public function show(string $token, SavedPassengerLinkService $savedPassengerLinkService): Response
    {
        $passenger = $savedPassengerLinkService->findInviteByToken($token);
        $valid = $passenger !== null && $passenger->hasActiveInvite();

        $title = $valid ? 'You are invited to Booke' : 'Invite expired';
        $body = $valid
            ? 'Download the Booke app and register with the invited phone number. The account owner will send a link request for you to accept.'
            : 'This invite link is invalid or has expired. Ask the person who invited you to send a new one.';

        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
            .e($title)
            .'</title></head><body style="font-family:sans-serif;max-width:36rem;margin:3rem auto;padding:0 1rem;color:#0f172a">'
            .'<h1>'.e($title).'</h1><p>'.e($body).'</p>'
            .'<p><a href="/app">Download Booke</a></p>'
            .'</body></html>';

        return response($html, $valid ? 200 : 410);
    }
}
