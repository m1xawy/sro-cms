<?php

namespace App\Services;

use App\Models\Donate;
use App\Models\Error;
use App\Models\SRO\Account\TbUser;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DonateService
{
    public function processPaypal(Request $request)
    {
        $config = config('donate.paypal');

        $request->validate(['price' => 'required|numeric|min:0.01']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'paypal process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Invalid package selected.'])->withInput();
        }

        $tokenResponse = Http::withBasicAuth($config['client_id'], $config['client_secret'])->asForm()->post($config['endpoint'].'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $tokenResponse->successful()) {
            $providerMessage = collect([$tokenResponse->json('message'), $tokenResponse->json('error_description'), $tokenResponse->json('error.message'), $tokenResponse->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$tokenResponse->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $tokenResponse->body()), 500), ' -');
            Error::log(['subject' => 'paypal process', 'message' => 'Unable to get PayPal access token: '.$providerError, 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to get PayPal access token.'])->withInput();
        }

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer '.$tokenResponse->json('access_token'),
            'PayPal-Request-Id' => (string) Str::uuid(),
        ])->post($config['endpoint'].'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'return_url' => route('callback', ['method' => 'paypal']),
                        'cancel_url' => route('account.donate'),
                    ],
                ],
            ],
            'purchase_units' => [
                [
                    'invoice_id' => (string) Str::uuid(),
                    'custom_id' => (string) $user?->id,
                    'amount' => [
                        'currency_code' => strtoupper($config['currency']),
                        'value' => number_format($package['price'], 2, '.', ''),
                    ],
                ],
            ],
        ]);

        if (! $response->successful()) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'paypal process', 'message' => 'Payment Failed: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: '.($response->json('error_description') ?? 'An error occurred')])->withInput();
        }

        $approvalLink = collect($response->json('links'))->firstWhere('rel', 'payer-action') ?? collect($response->json('links'))->firstWhere('rel', 'approve');
        if (! $approvalLink) {
            Error::log(['subject' => 'paypal process', 'message' => 'Payment Failed: Approval link not found. Order ID: '.($response->json('id') ?? 'unknown').' | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: Approval link not found.'])->withInput();
        }

        $separator = str_contains($approvalLink['href'], '?') ? '&' : '?';

        return redirect()->away($approvalLink['href'].$separator.'useraction=commit');
    }

    public function callbackPaypal(Request $request)
    {
        $config = config('donate.paypal');

        $request->validate(['token' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $token = (string) $request->get('token');

        $tokenResponse = Http::withBasicAuth($config['client_id'], $config['client_secret'])->asForm()->post($config['endpoint'].'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $tokenResponse->successful()) {
            $providerMessage = collect([$tokenResponse->json('message'), $tokenResponse->json('error_description'), $tokenResponse->json('error.message'), $tokenResponse->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$tokenResponse->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $tokenResponse->body()), 500), ' -');
            Error::log(['subject' => 'paypal callback', 'message' => 'Unable to get PayPal access token: '.$providerError, 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to get PayPal access token.'])->withInput();
        }

        $orderResponse = Http::withHeaders(['Content-Type' => 'application/json', 'Authorization' => 'Bearer '.$tokenResponse->json('access_token')])->get($config['endpoint'].'/v2/checkout/orders/'.rawurlencode($token));
        if (! $orderResponse->successful()) {
            $providerMessage = collect([$orderResponse->json('message'), $orderResponse->json('error_description'), $orderResponse->json('error.message'), $orderResponse->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$orderResponse->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $orderResponse->body()), 500), ' -');
            Error::log(['subject' => 'paypal callback', 'message' => 'Payment Failed: '.$providerError.' | PayPal order token: '.$token, 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: '.($orderResponse->json('error_description') ?? 'An error occurred')])->withInput();
        }

        if ($orderResponse->json('status') === 'APPROVED') {
            $captureResponse = Http::withHeaders(['Content-Type' => 'application/json', 'Authorization' => 'Bearer '.$tokenResponse->json('access_token'), 'PayPal-Request-Id' => (string) Str::uuid()])->post($config['endpoint'].'/v2/checkout/orders/'.rawurlencode($token).'/capture', new \stdClass);
            if (! $captureResponse->successful()) {
                $providerMessage = collect([$captureResponse->json('message'), $captureResponse->json('error_description'), $captureResponse->json('error.message'), $captureResponse->json('error')])->flatten()->filter()->first() ?: 'No error message';
                $providerError = trim('HTTP '.$captureResponse->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $captureResponse->body()), 500), ' -');
                Error::log(['subject' => 'paypal callback', 'message' => 'Payment Failed: '.$providerError.' | Order ID: '.$token, 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['paypal' => 'Payment Failed: '.($captureResponse->json('message') ?? 'An error occurred')])->withInput();
            }

            if ($captureResponse->json('status') !== 'COMPLETED') {
                Error::log(['subject' => 'paypal callback', 'message' => 'Payment not completed. Status: '.$captureResponse->json('status').' | Order ID: '.($captureResponse->json('id') ?? $token), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['paypal' => 'Payment not completed. Status: '.$captureResponse->json('status')])->withInput();
            }

            $order = $captureResponse->json();
        } else {
            if ($orderResponse->json('status') !== 'COMPLETED') {
                Error::log(['subject' => 'paypal callback', 'message' => 'Payment not completed. Status: '.$orderResponse->json('status').' | Order ID: '.($orderResponse->json('id') ?? $token), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['paypal' => 'Payment not completed. Status: '.$orderResponse->json('status')])->withInput();
            }

            $order = $orderResponse->json();
        }

        $orderId = (string) $order['id'];
        $customId = $orderResponse->json('purchase_units.0.custom_id') ?? $order['purchase_units'][0]['custom_id'] ?? $order['purchase_units'][0]['payments']['captures'][0]['custom_id'] ?? null;
        if (! $customId) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Unable to identify user. Order ID: '.$orderId.' | Amount: $'.($order['purchase_units'][0]['payments']['captures'][0]['amount']['value'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to identify user.'])->withInput();
        }

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? [];
        $paidAmount = $capture['amount']['value'] ?? null;
        $paidCurrency = strtoupper((string) ($capture['amount']['currency_code'] ?? ''));
        if (! $paidAmount || $paidCurrency !== strtoupper((string) $config['currency'])) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Unable to verify paid amount or currency. Order ID: '.$orderId.' | Amount: '.($paidAmount ?? 'missing').' '.$paidCurrency.' | User ID: '.$customId, 'jid' => is_numeric($customId) ? (int) $customId : null, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to verify paid amount.'])->withInput();
        }

        $package = collect($config['package'])->firstWhere('price', (float) $paidAmount);
        if (! $package) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Invalid package amount: $'.$paidAmount.' | Order ID: '.$orderId.' | User ID: '.$customId, 'jid' => is_numeric($customId) ? (int) $customId : null, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Invalid package amount: $'.$paidAmount])->withInput();
        }

        $user = User::find($customId);
        if (! $user) {
            Error::log(['subject' => 'paypal callback', 'message' => 'User not found. User ID: '.$customId.' | Order ID: '.$orderId, 'jid' => is_numeric($customId) ? (int) $customId : null, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'User not found.'])->withInput();
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Game account not found for user JID '.$user->jid.' | Order ID: '.$orderId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Game account not found.'])->withInput();
        }

        try {
            $donate = Donate::log(['method' => 'PayPal', 'transaction_id' => $orderId, 'status' => Donate::STATUS_PROCESSING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000') {
                Error::log(['subject' => 'paypal callback', 'message' => 'Payment already processed. Order ID: '.$orderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

                return redirect()->route('account.donate')->with('success', __('Payment already processed.'));
            }

            Error::log(['subject' => 'paypal callback', 'message' => 'Failed to store transaction: '.$e->getMessage().' | User ID: '.$user->jid.' | Order ID: '.$orderId, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        try {
            TbUser::updateSilk($tbUser->JID, $package['type'], $package['value']);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'paypal callback', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$user->jid.' | Order ID: '.$orderId, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->route('account.donate')->with('success', number_format($package['value']).' '.__('Silk has been added to your account.'));
    }

    public function processStripe(Request $request)
    {
        $config = config('donate.stripe');

        $request->validate(['price' => 'required|numeric|min:0.01']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'stripe process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['stripe' => 'Invalid package selected.'])->withInput();
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$config['secret_key'],
        ])->asForm()->post($config['endpoint'].'/v1/checkout/sessions', [
            'payment_method_types[]' => 'card',
            'line_items[0][price_data][currency]' => strtolower($config['currency']),
            'line_items[0][price_data][product_data][name]' => $package['name'],
            'line_items[0][price_data][unit_amount]' => (int) round($package['price'] * 100),
            'line_items[0][quantity]' => 1,
            'mode' => 'payment',
            'success_url' => route('callback', ['method' => 'stripe', 'status' => 'success']).'&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('callback', ['method' => 'stripe', 'status' => 'fail']),
            'metadata[jid]' => $user->jid,
            'metadata[package_price]' => $package['price'],
        ]);

        if (! $response->successful()) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'stripe process', 'message' => 'Payment Failed: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['stripe' => 'Payment Failed: '.($response->json('error.message') ?? 'An error occurred')])->withInput();
        }

        if (! $response->json('url') || ! $response->json('id')) {
            Error::log(['subject' => 'stripe process', 'message' => 'Payment Failed: Missing checkout URL/session ID. Session ID: '.($response->json('id') ?? 'unknown').' | Package: '.$package['name'].' ('.$package['price'].') | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['stripe' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log(['method' => 'Stripe', 'transaction_id' => (string) $response->json('id'), 'status' => Donate::STATUS_PENDING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (\Throwable $e) {
            Error::log(['subject' => 'stripe process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Session ID: '.$response->json('id').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($response->json('url'));
    }

    public function callbackStripe(Request $request)
    {
        $status = $request->query('status');
        $sessionId = $request->query('session_id');
        $donate = $sessionId ? Donate::where('transaction_id', (string) $sessionId)->first() : null;

        if ($status === 'success' && $donate) {
            return redirect()->route('account.donate')->with('success', $donate->status === Donate::STATUS_SUCCESS
                ? __('Payment successful! Your silk has been added to your account.')
                : __('Payment successful! Your silk will be added shortly.'));
        }

        Error::log(['subject' => 'stripe callback', 'message' => 'Stripe callback: payment cancelled or failed. Status: '.($status ?? 'missing').' | Session ID: '.($sessionId ?? 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

        return redirect()->route('account.donate')->withErrors(['stripe' => 'Payment was cancelled or failed. Please try again.']);
    }

    public function webhookStripe(Request $request)
    {
        $config = config('donate.stripe');
        $payload = $request->getContent();
        $sigHeader = (string) $request->header('Stripe-Signature');
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $sigHeader) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 't=')) {
                $timestamp = substr($part, 2);
            } elseif (str_starts_with($part, 'v1=')) {
                $signatures[] = substr($part, 3);
            }
        }

        if (! $timestamp || ! ctype_digit($timestamp) || ! $signatures || abs(time() - (int) $timestamp) > 300) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Invalid or expired signature timestamp. Timestamp: '.($timestamp ?? 'missing').' | Payload: '.Str::limit($payload, 500), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('Invalid signature', 400);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $config['webhook_secret']);
        $validSignature = false;
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $validSignature = true;
                break;
            }
        }

        if (! $validSignature) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Invalid signature detected. Timestamp: '.$timestamp.' | Payload: '.Str::limit($payload, 500), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('Invalid signature', 400);
        }

        $event = $request->json()->all();
        if (($event['type'] ?? '') !== 'checkout.session.completed') {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Unexpected event type: '.($event['type'] ?? 'unknown').' | Event ID: '.($event['id'] ?? 'unknown'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('OK', 200);
        }

        $session = $event['data']['object'] ?? [];
        $sessionId = (string) ($session['id'] ?? '');
        if (($session['payment_status'] ?? '') !== 'paid') {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Unexpected Payment Status: '.($session['payment_status'] ?? 'missing').' | Session ID: '.($sessionId ?: 'unknown').' | Amount: '.($session['amount_total'] ?? 'unknown').' '.($session['currency'] ?? ''), 'jid' => null, 'ip' => request()->ip()]);

            return response('OK', 200);
        }

        $donate = Donate::where('transaction_id', $sessionId)->first();
        if (! $donate) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Transaction not found. Session ID: '.($sessionId ?: 'unknown').' | Amount: '.($session['amount_total'] ?? 'unknown').' '.($session['currency'] ?? ''), 'jid' => null, 'ip' => request()->ip()]);

            return response('Transaction not found.', 409);
        }

        $expectedAmount = (int) round(((float) $donate->amount) * 100);
        $paidAmount = (int) ($session['amount_total'] ?? -1);
        $paidCurrency = strtolower((string) ($session['currency'] ?? ''));
        if ($paidAmount !== $expectedAmount || $paidCurrency !== strtolower((string) $config['currency'])) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Invalid payment amount or currency: '.$paidAmount.' '.$paidCurrency.' | Expected: '.$expectedAmount.' '.$config['currency'].' | Session ID: '.$sessionId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount or currency', 422);
        }

        $user = User::where('jid', $donate->jid)->first();
        if (! $user) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'User not found. User ID: '.$donate->jid.' | Session ID: '.$sessionId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('User not found', 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Session ID: '.$sessionId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Game account not found.', 404);
        }

        $claimed = Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING]);
        if ($claimed !== 1) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Transaction already processed. Session ID: '.$sessionId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Transaction not found or already processed.', 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'stripe webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$donate->jid.' | Session ID: '.$sessionId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function processNowpayments(Request $request)
    {
        $config = config('donate.nowpayments');

        $request->validate(['price' => 'required|numeric|min:1']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'nowpayments process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['nowpayments' => 'Invalid package selected.'])->withInput();
        }

        $response = Http::withHeaders([
            'x-api-key' => $config['api_key'],
            'Content-Type' => 'application/json',
        ])->post($config['endpoint'].'/invoice', [
            'price_amount' => $package['price'],
            'price_currency' => strtolower($config['currency']),
            'order_id' => (string) Str::uuid(),
            'order_description' => $package['name'],
            'ipn_callback_url' => route('webhook', ['method' => 'nowpayments']),
            'success_url' => route('callback', ['method' => 'nowpayments', 'status' => 'success']),
            'cancel_url' => route('callback', ['method' => 'nowpayments', 'status' => 'fail']),
        ]);

        if (! $response->successful()) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'nowpayments process', 'message' => 'Payment Failed: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['nowpayments' => 'Payment Failed: '.($response->json('message') ?? 'An error occurred')])->withInput();
        }

        if (! $response->json('invoice_url') || ! $response->json('id')) {
            Error::log(['subject' => 'nowpayments process', 'message' => 'Payment Failed: Missing invoice URL/ID. Invoice ID: '.($response->json('id') ?? 'unknown').' | Package: '.$package['name'].' ('.$package['price'].') | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['nowpayments' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log(['method' => 'NOWPayments', 'transaction_id' => (string) $response->json('id'), 'status' => Donate::STATUS_PENDING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (\Throwable $e) {
            Error::log(['subject' => 'nowpayments process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Invoice ID: '.$response->json('id').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($response->json('invoice_url'));
    }

    public function callbackNowpayments(Request $request)
    {
        $status = $request->query('status');
        $invoiceId = $request->query('invoice_id');
        $donate = $invoiceId ? Donate::where('transaction_id', (string) $invoiceId)->first() : null;

        if ($status === 'success') {
            return redirect()->route('account.donate')->with('success', __('Payment successful! Your silk will be added shortly.'));
        }

        Error::log(['subject' => 'nowpayments callback', 'message' => 'NowPayments callback: payment failed or cancelled. Status: '.($status ?? 'missing').' | Invoice ID: '.($invoiceId ?? 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

        return redirect()->route('account.donate')->withErrors(['nowpayments' => 'Payment failed or was cancelled. Please try again.']);
    }

    public function webhookNowpayments(Request $request)
    {
        $config = config('donate.nowpayments');
        $data = $request->json()->all();
        $received = (string) $request->header('x-nowpayments-sig');

        $sorted = $data;
        $paths = [[]];
        while ($paths) {
            $path = array_pop($paths);
            $node = &$sorted;
            foreach ($path as $segment) {
                $node = &$node[$segment];
            }
            if (! array_is_list($node)) {
                ksort($node);
            }
            foreach (array_keys($node) as $key) {
                if (is_array($node[$key])) {
                    $childPath = $path;
                    $childPath[] = $key;
                    $paths[] = $childPath;
                }
            }
            unset($node);
        }

        $hash = hash_hmac('sha512', json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $config['ipn_secret']);
        if ($received === '' || ! hash_equals($hash, $received)) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Invalid signature detected | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('Invalid signature', 400);
        }

        if (($data['payment_status'] ?? '') !== 'finished') {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Wrong payment status: '.($data['payment_status'] ?? 'missing').' | Invoice ID: '.($data['invoice_id'] ?? 'unknown').' | Payment ID: '.($data['payment_id'] ?? 'unknown').' | Amount: '.($data['price_amount'] ?? 'unknown'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('OK', 200);
        }

        $donate = Donate::where('transaction_id', (string) ($data['invoice_id'] ?? ''))->first();
        if (! $donate) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Transaction not found. Invoice ID: '.($data['invoice_id'] ?? 'unknown').' | Payment ID: '.($data['payment_id'] ?? 'unknown').' | Amount: '.($data['price_amount'] ?? 'unknown'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return response('Transaction not found.', 409);
        }

        $paidAmount = (float) ($data['price_amount'] ?? 0);
        $paidCurrency = strtolower((string) ($data['price_currency'] ?? ''));
        if (abs($paidAmount - (float) $donate->amount) > 0.001 || $paidCurrency !== strtolower((string) $config['currency'])) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Invalid payment amount or currency: '.$paidAmount.' '.$paidCurrency.' | Expected: '.$donate->amount.' '.$config['currency'].' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount or currency', 422);
        }

        $user = User::where('jid', $donate->jid)->first();
        if (! $user) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'User not found. User ID: '.$donate->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('User not found', 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Game account not found.', 404);
        }

        $claimed = Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING]);
        if ($claimed !== 1) {
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Transaction already processed. Invoice ID: '.($data['invoice_id'] ?? 'unknown').' | Payment ID: '.($data['payment_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Transaction not found or already processed.', 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'nowpayments webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$donate->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function processFawaterk(Request $request)
    {
        $config = config('donate.fawaterk');

        $request->validate(['price' => 'required|numeric|min:5']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'fawaterk process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['fawaterk' => 'Invalid package selected.'])->withInput();
        }

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer '.$config['api_key'],
        ])->post($config['endpoint'].'/api/v2/createInvoiceLink', [
            'cartTotal' => $package['price'],
            'currency' => $config['currency'],
            'customer' => [
                'first_name' => $user->username,
                'email' => $user->email,
            ],
            'redirectionUrls' => [
                'successUrl' => route('callback', ['method' => 'fawaterk', 'status' => 'success']),
                'failUrl' => route('callback', ['method' => 'fawaterk', 'status' => 'fail']),
                'pendingUrl' => route('callback', ['method' => 'fawaterk', 'status' => 'pending']),
            ],
            'cartItems' => [
                [
                    'name' => $package['name'],
                    'price' => $package['price'],
                    'quantity' => 1,
                ],
            ],
        ]);

        if (! $response->successful() || $response->json('status') !== 'success') {
            $errorMessage = is_array($response->json('message')) ? collect($response->json('message'))->flatten()->first() : $response->json('message');
            $errorMessage = $errorMessage ?: 'An error occurred';

            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'fawaterk process', 'message' => 'Payment Failed: '.$errorMessage.' | API: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['fawaterk' => 'Payment Failed: '.$errorMessage])->withInput();
        }

        if (! $response->json('data.url') || ! $response->json('data.invoiceId')) {
            Error::log(['subject' => 'fawaterk process', 'message' => 'Payment Failed: Missing payment URL/invoice ID. Invoice ID: '.($response->json('data.invoiceId') ?? 'unknown').' | Package: '.$package['name'].' ('.$package['price'].') | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['fawaterk' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log([
                'method' => 'Fawaterk',
                'transaction_id' => (string) $response->json('data.invoiceId'),
                'status' => Donate::STATUS_PENDING,
                'amount' => $package['price'],
                'type' => $package['type'],
                'value' => $package['value'],
                'jid' => $user->jid,
                'ip' => request()->ip(),
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000') {
                Error::log(['subject' => 'fawaterk process', 'message' => 'This invoice was already processed. Invoice ID: '.$response->json('data.invoiceId').' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['fawaterk' => 'This invoice was already processed.'])->withInput();
            }

            Error::log(['subject' => 'fawaterk process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Invoice ID: '.$response->json('data.invoiceId').' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($response->json('data.url'));
    }

    public function callbackFawaterk(Request $request)
    {
        $status = $request->query('status');
        $invoiceId = $request->query('invoice_id');
        $donate = $invoiceId ? Donate::where('transaction_id', (string) $invoiceId)->first() : null;

        if ($status === 'success') {
            return redirect()->route('account.donate')->with('success', __('Payment successful! Your silk will be added shortly.'));
        }

        if ($status === 'fail') {
            Error::log(['subject' => 'fawaterk callback', 'message' => 'Fawaterk callback: payment failed | Invoice ID: '.($invoiceId ?? 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

            return redirect()->route('account.donate')->withErrors(['fawaterk' => 'Payment failed. Please try again.']);
        }

        if ($status === 'pending') {
            Error::log(['subject' => 'fawaterk callback', 'message' => 'Fawaterk callback: payment pending | Invoice ID: '.($invoiceId ?? 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

            return redirect()->route('account.donate')->with('info', __('Payment is pending. Your silk will be added once confirmed.'));
        }

        Error::log(['subject' => 'fawaterk callback', 'message' => 'Fawaterk callback: unknown status ('.($status ?? 'missing').') | Invoice ID: '.($invoiceId ?? 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

        return redirect()->route('account.donate')->withErrors(['fawaterk' => 'Unknown payment status.']);
    }

    public function webhookFawaterk(Request $request)
    {
        $config = config('donate.fawaterk');
        $data = $request->all();

        $hash = hash_hmac('sha256', 'InvoiceId='.($data['invoice_id'] ?? '').'&InvoiceKey='.($data['invoice_key'] ?? '').'&PaymentMethod='.($data['payment_method'] ?? ''), $config['provider_key']);
        if (! hash_equals($hash, (string) ($data['hashKey'] ?? ''))) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Invalid hash detected for invoice: '.($data['invoice_id'] ?? 'unknown').' | Payment method: '.($data['payment_method'] ?? 'unknown'), 'ip' => request()->ip()]);

            return response('Invalid Hash', 400);
        }

        if (($data['invoice_status'] ?? '') !== 'paid') {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Unexpected invoice status: '.($data['invoice_status'] ?? 'missing').' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('Not paid', 200);
        }

        $donate = Donate::where('transaction_id', (string) ($data['invoice_id'] ?? ''))->first();
        if (! $donate) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Transaction not found. Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('Transaction not found.', 409);
        }

        $paidCurrency = $data['paidCurrency'] ?? $data['paid_currency'] ?? $data['currency'] ?? null;
        $paidAmount = $data['paidAmount'] ?? $data['paid_amount'] ?? $data['invoice_amount'] ?? null;
        $normalizedPaidAmount = $paidAmount !== null ? (float) str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', (string) $paidAmount)) : null;
        if (($paidCurrency !== null && strtoupper((string) $paidCurrency) !== strtoupper((string) $config['currency']))
            || ($normalizedPaidAmount !== null && abs($normalizedPaidAmount - (float) $donate->amount) > 0.001)) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Invalid payment amount or currency: '.($paidAmount ?? 'unknown').' '.($paidCurrency ?? 'unknown').' | Expected: '.$donate->amount.' '.$config['currency'].' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount or currency', 422);
        }

        $user = User::where('jid', $donate->jid)->first();
        if (! $user) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'User not found. User ID: '.$donate->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('User not found', 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Game account not found.', 404);
        }

        $claimed = Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING]);
        if ($claimed !== 1) {
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Transaction already processed. Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Transaction already processed.', 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'fawaterk webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$donate->jid.' | Invoice ID: '.($data['invoice_id'] ?? 'unknown'), 'jid' => $donate->jid, 'ip' => request()->ip()]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function processMaxicard(Request $request)
    {
        $config = config('donate.maxicard');

        $request->validate([
            'code' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = Auth::user();
        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'maxicard process', 'message' => 'Game account not found for user JID '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Game account not found.'])->withInput();
        }

        $escape = fn ($value) => htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = trim('<?xml version="1.0" encoding="utf-8"?>
        <APIRequest>
            <params>
                <username>'.$escape($config['api_key']).'</username>
                <password>'.$escape($config['api_password']).'</password>
                <cmd>epinadd</cmd>
                <epinusername>'.$escape($user->username).'</epinusername>
                <epincode>'.$escape($request->code).'</epincode>
                <epinpass>'.$escape($request->password).'</epinpass>
            </params>
        </APIRequest>');

        $response = Http::asForm()->timeout(20)->post($config['endpoint'], [
            'data' => $xml,
        ]);

        if (! $response->successful()) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'maxicard process', 'message' => 'Payment Failed: '.$providerError, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Payment Failed: An error occurred'])->withInput();
        }

        $xml = simplexml_load_string($response->body(), \SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            Error::log(['subject' => 'maxicard process', 'message' => 'Invalid response from payment provider: '.Str::limit($response->body(), 500), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Invalid response from payment provider.'])->withInput();
        }

        if (trim((string) $xml->params->durum) !== 'ok' || intval(trim((string) $xml->params->siparis_no)) <= 0) {
            $providerMessage = trim((string) $xml->params->aciklama);
            Error::log(['subject' => 'maxicard process', 'message' => 'Payment Failed: '.$providerMessage.' | durum: '.trim((string) $xml->params->durum).' | Order ID: '.trim((string) $xml->params->siparis_no).' | Amount: '.trim((string) $xml->params->tutar), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Payment Failed: '.$providerMessage])->withInput();
        }

        $rawAmount = trim((string) $xml->params->tutar);
        $providerAmount = (float) str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', $rawAmount));
        $package = collect($config['package'])->firstWhere('price', $providerAmount);
        if (! $package) {
            Error::log(['subject' => 'maxicard process', 'message' => 'Invalid package price. Provider amount: '.$providerAmount.' | Raw amount: '.$rawAmount.' | Order ID: '.trim((string) $xml->params->siparis_no), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Invalid package price.'])->withInput();
        }

        $providerOrderId = intval(trim((string) $xml->params->siparis_no));

        try {
            $donate = Donate::log(['method' => 'MaxiCard', 'transaction_id' => $providerOrderId, 'status' => Donate::STATUS_PROCESSING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000') {
                Error::log(['subject' => 'maxicard process', 'message' => 'Payment already processed (duplicate e-PIN). Order ID: '.$providerOrderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

                return redirect()->route('account.donate')->with('success', __('Payment already processed.'));
            }

            Error::log(['subject' => 'maxicard process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Order ID: '.$providerOrderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        try {
            TbUser::updateSilk($tbUser->JID, $package['type'], $package['value']);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'maxicard process', 'message' => 'Failed to complete payment: '.$e->getMessage().' | Order ID: '.$providerOrderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->route('account.donate')->with('success', number_format($package['value']).' '.__('Silk has been added to your account.'));
    }

    public function processHipocard(Request $request)
    {
        $config = config('donate.hipocard');

        $request->validate([
            'code' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = Auth::user();
        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'hipocard process', 'message' => 'Game account not found for user JID '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipocard' => 'Game account not found.'])->withInput();
        }

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'api-key' => $config['api_key'],
            'api-secret' => $config['api_password'],
        ])->post($config['endpoint'], [
            'epin_code' => $request->code,
            'epin_secret' => $request->password,
            'player_name' => $user->username,
            'used_ip' => $request->ip(),
        ]);

        if (! $response->successful() || $response->json('success') !== true) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'hipocard process', 'message' => 'Payment Failed: '.$providerError, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipocard' => 'Payment Failed: '.($response->json('message') ?? 'An error occurred')])->withInput();
        }

        $rawAmount = $response->json('data.total_sales');
        $providerAmount = (float) str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', (string) $rawAmount));
        $package = collect($config['package'])->firstWhere('price', $providerAmount);
        if (! $package) {
            Error::log(['subject' => 'hipocard process', 'message' => 'Invalid package price. Provider amount: '.$providerAmount.' | Raw amount: '.($rawAmount ?? 'unknown').' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipocard' => 'Invalid package price.'])->withInput();
        }

        $transactionId = 'hipocard-'.substr(hash('sha256', 'hipocard|'.trim($request->code)), 0, 32);

        try {
            $donate = Donate::log(['method' => 'HipoCard', 'transaction_id' => $transactionId, 'status' => Donate::STATUS_PROCESSING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000') {
                Error::log(['subject' => 'hipocard process', 'message' => 'Payment already processed (duplicate e-PIN). Transaction ID: '.$transactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

                return redirect()->route('account.donate')->with('success', __('Payment already processed.'));
            }

            Error::log(['subject' => 'hipocard process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Transaction ID: '.$transactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        try {
            TbUser::updateSilk($tbUser->JID, $package['type'], $package['value']);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'hipocard process', 'message' => 'Failed to complete payment: '.$e->getMessage().' | Transaction ID: '.$transactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->route('account.donate')->with('success', number_format($package['value']).' '.__('Silk has been added to your account.'));
    }

    public function processHipopay(Request $request)
    {
        $config = config('donate.hipopay');

        $request->validate(['price' => 'required|numeric|min:0.01']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'hipopay process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipopay' => 'Invalid package selected.'])->withInput();
        }

        $hash = base64_encode(hash_hmac('sha256', $user->jid.trim($user->email).$user->username.$config['api_key'], $config['api_password'], true));
        $referenceId = (string) Str::uuid();

        $response = Http::asForm()->post($config['endpoint'], [
            'api_key' => $config['api_key'],
            'api_secret' => $config['api_password'],
            'user_id' => $user->jid,
            'username' => $user->username,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'hash' => $hash,
            'pro' => true,
            'product' => [
                'name' => $package['name'],
                'price' => (int) round($package['price'] * 100),
                'reference_id' => $referenceId,
                'commission_type' => $config['commission_type'],
            ],
        ]);

        if (! $response->successful() || $response->json('success') !== true) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'hipopay process', 'message' => 'Payment Failed: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipopay' => 'Payment Failed: '.($response->json('message') ?? 'An error occurred')])->withInput();
        }

        if (! $response->json('data.payment_url')) {
            $providerMessage = collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message';
            $providerError = trim('HTTP '.$response->status().' - '.$providerMessage.' - '.Str::limit(trim((string) $response->body()), 500), ' -');
            Error::log(['subject' => 'hipopay process', 'message' => 'Payment Failed: Missing payment URL. | API: '.$providerError.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipopay' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log(['method' => 'HipoPay', 'transaction_id' => $referenceId, 'status' => Donate::STATUS_PENDING, 'amount' => $package['price'], 'type' => $package['type'], 'value' => $package['value'], 'jid' => $user->jid]);
        } catch (\Throwable $e) {
            Error::log(['subject' => 'hipopay process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | User ID: '.$user->jid.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($response->json('data.payment_url'));
    }

    public function webhookHipopay(Request $request)
    {
        $config = config('donate.hipopay');
        $data = $request->json()->all();
        $providerTransactionId = (string) ($data['transaction_id'] ?? '');

        $hash = base64_encode(hash_hmac('sha256', $providerTransactionId.($data['user_id'] ?? '').($data['email'] ?? '').($data['name'] ?? '').($data['status'] ?? '').$config['api_key'], $config['api_password'], true));
        if (! hash_equals($hash, (string) ($data['hash'] ?? ''))) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Invalid hash detected. Transaction ID: '.($providerTransactionId ?: 'unknown').' | User ID: '.($data['user_id'] ?? 'missing'), 'ip' => request()->ip()]);

            return response('Invalid Hash', 400);
        }

        if (($data['status'] ?? '') !== 'success') {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Payment not successful: '.($data['status'] ?? 'missing').' | Transaction ID: '.$providerTransactionId.' | User ID: '.($data['user_id'] ?? 'missing').' | Amount: '.($data['payment_total'] ?? 'unknown'), 'ip' => request()->ip()]);

            return response('Payment not successful', 422);
        }

        $user = User::where('jid', $data['user_id'] ?? null)->first();
        if (! $user) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'User not found. User ID: '.($data['user_id'] ?? 'missing').' | Transaction ID: '.$providerTransactionId, 'jid' => is_numeric($data['user_id'] ?? null) ? (int) $data['user_id'] : null, 'ip' => request()->ip()]);

            return response('User not found', 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Transaction ID: '.$providerTransactionId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Game account not found.', 404);
        }

        $product = is_array($data['product'] ?? null) ? $data['product'] : [];
        $referenceId = $product['reference_id'] ?? $product['sku'] ?? $data['reference_id'] ?? null;
        if (! $referenceId) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Missing payment reference. Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Missing payment reference.', 422);
        }

        $donate = Donate::where('method', 'HipoPay')->where('transaction_id', (string) $referenceId)->where('jid', $user->jid)->first();
        if (! $donate) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'No matching pending transaction. Reference ID: '.$referenceId.' | Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid.' | Amount: '.($data['payment_total'] ?? 'missing'), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('No matching pending transaction.', 422);
        }

        $paidAmount = (float) preg_replace('/[^0-9]/', '', (string) ($data['payment_total'] ?? 0)) / 100;
        if (abs($paidAmount - (float) $donate->amount) > 0.001) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Invalid payment amount: '.$paidAmount.' | Expected: '.$donate->amount.' | Reference ID: '.$referenceId.' | Transaction ID: '.$providerTransactionId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount', 422);
        }

        $claimed = Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING, 'desc' => $providerTransactionId]);
        if ($claimed !== 1) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Transaction already processed. Reference ID: '.$referenceId.' | Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Transaction already processed.', 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            throw $e;
        }

        return response('OK', 200);
    }
}
