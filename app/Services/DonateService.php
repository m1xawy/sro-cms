<?php

namespace App\Services;

use App\Models\Donate;
use App\Models\Error;
use App\Models\SRO\Account\TbUser;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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

        $tokenResponse = Http::withBasicAuth($config['client_id'], $config['client_secret'])->withHeaders(['Accept' => 'application/json'])->asForm()->timeout(20)->post($config['endpoint'].'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $tokenResponse->successful() || ! $tokenResponse->json('access_token')) {
            Error::log(['subject' => 'paypal process', 'message' => 'Unable to get PayPal access token: '.trim('HTTP '.$tokenResponse->status().' - '.(collect([$tokenResponse->json('message'), $tokenResponse->json('error_description'), $tokenResponse->json('error.message'), $tokenResponse->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $tokenResponse->body()), 500), ' -'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to get PayPal access token.'])->withInput();
        }

        $response = Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer '.$tokenResponse->json('access_token'),
            'PayPal-Request-Id' => (string) Str::uuid(),
        ])->timeout(20)->post($config['endpoint'].'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'return_url' => route('callback', ['method' => 'paypal']),
                        'cancel_url' => route('account.donate'),
                        'user_action' => 'PAY_NOW',
                        'shipping_preference' => 'NO_SHIPPING',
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
            Error::log(['subject' => 'paypal process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: '.($response->json('message') ?? $response->json('details.0.description') ?? $response->json('error_description') ?? 'An error occurred')])->withInput();
        }

        $approvalLink = collect($response->json('links'))->firstWhere('rel', 'payer-action') ?? collect($response->json('links'))->firstWhere('rel', 'approve');
        if (! $approvalLink || empty($approvalLink['href'])) {
            Error::log(['subject' => 'paypal process', 'message' => 'Payment Failed: Approval link not found. Order ID: '.($response->json('id') ?? 'unknown').' | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: Approval link not found.'])->withInput();
        }

        return redirect()->away($approvalLink['href']);
    }

    public function callbackPaypal(Request $request)
    {
        $config = config('donate.paypal');

        $request->validate(['token' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $token = (string) $request->get('token');

        $tokenResponse = Http::withBasicAuth($config['client_id'], $config['client_secret'])->withHeaders(['Accept' => 'application/json'])->asForm()->timeout(20)->post($config['endpoint'].'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $tokenResponse->successful() || ! $tokenResponse->json('access_token')) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Unable to get PayPal access token: '.trim('HTTP '.$tokenResponse->status().' - '.(collect([$tokenResponse->json('message'), $tokenResponse->json('error_description'), $tokenResponse->json('error.message'), $tokenResponse->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $tokenResponse->body()), 500), ' -'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Unable to get PayPal access token.'])->withInput();
        }

        $orderResponse = Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer '.$tokenResponse->json('access_token'),
        ])->timeout(20)->get($config['endpoint'].'/v2/checkout/orders/'.rawurlencode($token));
        if (! $orderResponse->successful()) {
            Error::log(['subject' => 'paypal callback', 'message' => 'Payment Failed: '.trim('HTTP '.$orderResponse->status().' - '.(collect([$orderResponse->json('message'), $orderResponse->json('error_description'), $orderResponse->json('error.message'), $orderResponse->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $orderResponse->body()), 500), ' -').' | PayPal order token: '.$token, 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paypal' => 'Payment Failed: '.($orderResponse->json('message') ?? $orderResponse->json('details.0.description') ?? $orderResponse->json('error_description') ?? 'An error occurred')])->withInput();
        }

        if ($orderResponse->json('status') === 'APPROVED') {
            $captureResponse = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer '.$tokenResponse->json('access_token'),
                'PayPal-Request-Id' => (string) Str::uuid(),
            ])->timeout(20)->post($config['endpoint'].'/v2/checkout/orders/'.rawurlencode($token).'/capture', new \stdClass);
            if (! $captureResponse->successful()) {
                Error::log(['subject' => 'paypal callback', 'message' => 'Payment Failed: '.trim('HTTP '.$captureResponse->status().' - '.(collect([$captureResponse->json('message'), $captureResponse->json('error_description'), $captureResponse->json('error.message'), $captureResponse->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $captureResponse->body()), 500), ' -').' | Order ID: '.$token, 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['paypal' => 'Payment Failed: '.($captureResponse->json('message') ?? $captureResponse->json('details.0.description') ?? 'An error occurred')])->withInput();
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
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$config['secret_key'],
            'Idempotency-Key' => (string) Str::uuid(),
        ])->asForm()->timeout(20)->post($config['endpoint'].'/v1/checkout/sessions', [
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
            Error::log(['subject' => 'stripe process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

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
        if (empty($config['webhook_secret'])) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Webhook secret is not configured.', 'jid' => null, 'ip' => request()->ip()]);

            return response('Webhook secret is not configured.', 500);
        }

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

        if (! collect($signatures)->contains(fn ($signature) => hash_equals(hash_hmac('sha256', $timestamp.'.'.$payload, $config['webhook_secret']), $signature))) {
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
        if ($paidAmount !== $expectedAmount || strtolower((string) ($session['currency'] ?? '')) !== strtolower((string) $config['currency'])) {
            Error::log(['subject' => 'stripe webhook', 'message' => 'Invalid payment amount or currency: '.$paidAmount.' '.strtolower((string) ($session['currency'] ?? '')).' | Expected: '.$expectedAmount.' '.$config['currency'].' | Session ID: '.$sessionId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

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

        if (Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING]) !== 1) {
            if ($donate->refresh()->status === Donate::STATUS_SUCCESS) {
                return response('OK', 200);
            }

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

    public function processBinance(Request $request)
    {
        $config = config('donate.binance');

        $request->validate(['price' => 'required|numeric|min:0.01']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'binance process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['binance' => 'Invalid package selected.'])->withInput();
        }

        $merchantTradeNo = strtoupper(str_replace('-', '', (string) Str::uuid()));
        $currency = strtoupper((string) ($config['currency'] ?? 'USD'));

        $payload = [
            'env' => [
                'terminalType' => 'WEB',
                'orderClientIp' => $request->ip(),
            ],
            'merchantTradeNo' => $merchantTradeNo,
            ...(in_array($currency, ['USDT', 'USDC', 'BUSD', 'BNB', 'BTC', 'ETH', 'BCH', 'ADA', 'DOGE', 'DOT', 'SOL', 'XRP', 'TRX', 'LTC', 'SHIB', 'MATIC', 'AVAX', 'ATOM', 'LINK', 'UNI', 'XLM', 'ETC', 'FIL', 'APT', 'ARB', 'OP', 'TON', 'SUI'], true)
                ? ['orderAmount' => (float) $package['price'], 'currency' => $currency]
                : ['fiatAmount' => (float) $package['price'], 'fiatCurrency' => $currency]),
            'description' => mb_substr($package['name'].' - '.config('app.name'), 0, 256),
            'goodsDetails' => [[
                'goodsType' => '02',
                'goodsCategory' => '6000',
                'referenceGoodsId' => $merchantTradeNo,
                'goodsName' => mb_substr(trim((string) preg_replace('/[^\p{L}\p{N} .,:;#()&\/\+\-_]/u', ' ', (string) $package['name'])) ?: 'Silk Package', 0, 256),
                'goodsDetail' => mb_substr($package['name'].' for '.config('app.name'), 0, 256),
            ]],
            'returnUrl' => route('callback', ['method' => 'binance', 'status' => 'success']),
            'cancelUrl' => route('callback', ['method' => 'binance', 'status' => 'fail']),
            'webhookUrl' => route('webhook', ['method' => 'binance']),
            'passThroughInfo' => (string) $user->jid,
        ];

        try {
            if (empty($config['endpoint']) || empty($config['api_key']) || empty($config['api_secret'])) {
                throw new \RuntimeException('Binance Pay API credentials are not configured.');
            }

            $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($body === false) {
                throw new \RuntimeException('Unable to encode Binance Pay request.');
            }

            $timestamp = (string) (int) round(microtime(true) * 1000);
            $nonce = Str::random(32);

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'BinancePay-Timestamp' => $timestamp,
                'BinancePay-Nonce' => $nonce,
                'BinancePay-Certificate-SN' => trim((string) $config['api_key']),
                'BinancePay-Signature' => strtoupper(hash_hmac('sha512', $timestamp."\n".$nonce."\n".$body."\n", trim((string) $config['api_secret']))),
            ])->connectTimeout(10)->timeout(20)->withBody($body, 'application/json')->post(rtrim((string) $config['endpoint'], '/').'/binancepay/openapi/v3/order');

            $json = json_decode((string) $response->body(), true, 512, JSON_BIGINT_AS_STRING);
            if (! $response->successful() || ! is_array($json) || ($json['status'] ?? '') !== 'SUCCESS') {
                throw new \RuntimeException(trim('HTTP '.$response->status().' - '.(is_array($json) ? ($json['code'] ?? $response->status()) : $response->status()).' - '.(collect([is_array($json) ? ($json['errorMessage'] ?? null) : null, is_array($json) ? ($json['msg'] ?? null) : null, is_array($json) ? ($json['message'] ?? null) : null, is_array($json) ? ($json['errorData'] ?? null) : null])->flatten()->filter()->first() ?: trim(Str::limit((string) $response->body(), 300))), ' -'));
            }

            $result = is_array($json['data'] ?? null) ? $json['data'] : [];
        } catch (\Throwable $e) {
            Error::log(['subject' => 'binance process', 'message' => 'Payment Failed: '.$e->getMessage().' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['binance' => 'Payment Failed: An error occurred'])->withInput();
        }

        if (empty($result['checkoutUrl']) || empty($result['prepayId']) || ! isset($result['totalFee'], $result['currency'])) {
            Error::log(['subject' => 'binance process', 'message' => 'Payment Failed: Missing checkout URL/prepay ID. Prepay ID: '.($result['prepayId'] ?? 'unknown').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['binance' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log([
                'method' => $config['name'] ?? 'Binance Pay',
                'transaction_id' => $merchantTradeNo,
                'status' => Donate::STATUS_PENDING,
                'amount' => $package['price'],
                'type' => $package['type'],
                'value' => $package['value'],
                'desc' => json_encode([
                    'package_amount' => (string) $package['price'],
                    'package_currency' => $currency,
                    'total_fee' => (string) $result['totalFee'],
                    'currency' => strtoupper((string) $result['currency']),
                    'prepay_id' => (string) $result['prepayId'],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'jid' => $user->jid,
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            Error::log(['subject' => 'binance process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Trade No: '.$merchantTradeNo.' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($result['checkoutUrl']);
    }

    public function callbackBinance(Request $request)
    {
        if ($request->query('status') === 'success') {
            return redirect()->route('account.donate')->with('success', __('Thank you! Your payment is being processed and your silk will be added once confirmed.'));
        }

        Error::log(['subject' => 'binance callback', 'message' => 'Binance Pay callback: payment failed or cancelled. Status: '.($request->query('status') ?? 'missing').' | Prepay ID: '.($request->query('prepayId') ?? $request->query('prepay_id') ?? 'unknown').' | User ID: '.(Auth::user()?->jid ?? 'guest'), 'jid' => Auth::user()?->jid, 'ip' => request()->ip()]);

        return redirect()->route('account.donate')->withErrors(['binance' => 'Payment failed or was cancelled. Please try again.']);
    }

    public function webhookBinance(Request $request)
    {
        $config = config('donate.binance');
        $payload = (string) $request->getContent();
        $timestamp = (string) $request->header('BinancePay-Timestamp', '');
        $nonce = (string) $request->header('BinancePay-Nonce', '');

        if ($timestamp === '' || $nonce === '' || $payload === '') {
            Error::log(['subject' => 'binance webhook', 'message' => 'Missing webhook headers or payload.', 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Invalid request'], 400);
        }

        $newSignature = (string) $request->header('BinancePay-Signature-New', '');
        $signature = $newSignature !== '' ? $newSignature : (string) $request->header('BinancePay-Signature', '');
        $certSerial = $newSignature !== '' ? (string) $request->header('BinancePay-Certificate-SN-New', '') : (string) $request->header('BinancePay-Certificate-SN', '');

        if ($certSerial === '' || $signature === '') {
            Error::log(['subject' => 'binance webhook', 'message' => 'Missing webhook signature or certificate serial.', 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Invalid signature'], 401);
        }

        try {
            $cacheKey = 'binance_certificates_'.md5((string) ($config['endpoint'] ?? '').'|'.($newSignature !== '' ? '/binancepay/openapi/certificates-new' : '/binancepay/openapi/certificates').'|'.(string) ($config['api_key'] ?? ''));
            $cached = Cache::get($cacheKey);
            $certs = is_array($cached['certs'] ?? null) ? $cached['certs'] : [];

            $publicKey = null;
            foreach ($certs as $cert) {
                if (is_array($cert) && ! empty($cert['certPublic']) && ($newSignature !== '' ? (string) ($cert['certSerial'] ?? '') === $certSerial : strcasecmp((string) ($cert['certSerial'] ?? ''), $certSerial) === 0)) {
                    $publicKey = (string) $cert['certPublic'];
                    break;
                }
            }

            if ($publicKey === null && (empty($cached['fetched_at']) || time() - (int) $cached['fetched_at'] > 60)) {
                if (empty($config['endpoint']) || empty($config['api_key']) || empty($config['api_secret'])) {
                    throw new \RuntimeException('Binance Pay API credentials are not configured.');
                }

                $requestTimestamp = (string) (int) round(microtime(true) * 1000);
                $requestNonce = Str::random(32);

                $response = Http::withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'BinancePay-Timestamp' => $requestTimestamp,
                    'BinancePay-Nonce' => $requestNonce,
                    'BinancePay-Certificate-SN' => trim((string) $config['api_key']),
                    'BinancePay-Signature' => strtoupper(hash_hmac('sha512', $requestTimestamp."\n".$requestNonce."\n{}\n", trim((string) $config['api_secret']))),
                ])->connectTimeout(10)->timeout(20)->withBody('{}', 'application/json')->post(rtrim((string) $config['endpoint'], '/').($newSignature !== '' ? '/binancepay/openapi/certificates-new' : '/binancepay/openapi/certificates'));

                $json = json_decode((string) $response->body(), true, 512, JSON_BIGINT_AS_STRING);
                if (! $response->successful() || ! is_array($json) || ($json['status'] ?? '') !== 'SUCCESS') {
                    throw new \RuntimeException(trim('HTTP '.$response->status().' - '.(is_array($json) ? ($json['code'] ?? $response->status()) : $response->status()).' - '.(collect([is_array($json) ? ($json['errorMessage'] ?? null) : null, is_array($json) ? ($json['msg'] ?? null) : null, is_array($json) ? ($json['message'] ?? null) : null, is_array($json) ? ($json['errorData'] ?? null) : null])->flatten()->filter()->first() ?: trim(Str::limit((string) $response->body(), 300))), ' -'));
                }

                $certs = is_array($json['data'] ?? null) ? $json['data'] : [];
                if (isset($certs['certPublic'])) {
                    $certs = [$certs];
                }

                Cache::put($cacheKey, ['fetched_at' => time(), 'certs' => $certs], 86400);

                foreach ($certs as $cert) {
                    if (is_array($cert) && ! empty($cert['certPublic']) && ($newSignature !== '' ? (string) ($cert['certSerial'] ?? '') === $certSerial : strcasecmp((string) ($cert['certSerial'] ?? ''), $certSerial) === 0)) {
                        $publicKey = (string) $cert['certPublic'];
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Unable to fetch Binance Pay certificates: '.$e->getMessage(), 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Verification unavailable'], 500);
        }

        if ($publicKey === null
            || ($decodedSignature = base64_decode($signature, true)) === false
            || $decodedSignature === ''
            || ($key = openssl_pkey_get_public($publicKey)) === false
            || openssl_verify($timestamp."\n".$nonce."\n".$payload."\n", $decodedSignature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Invalid signature detected. Certificate SN: '.$certSerial, 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Invalid signature'], 401);
        }

        $event = json_decode($payload, true, 512, JSON_BIGINT_AS_STRING);
        if (! is_array($event)) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Invalid JSON payload: '.Str::limit($payload, 500), 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Invalid payload'], 400);
        }

        $data = $event['data'] ?? [];
        if (is_string($data)) {
            $data = json_decode($data, true, 512, JSON_BIGINT_AS_STRING);
        }
        $data = is_array($data) ? $data : [];

        if (($event['bizType'] ?? '') !== 'PAY' || ($event['bizStatus'] ?? '') !== 'PAY_SUCCESS') {
            Error::log(['subject' => 'binance webhook', 'message' => 'Ignored Binance Pay notification: '.($event['bizType'] ?? '').' / '.($event['bizStatus'] ?? '').' | Trade No: '.($data['merchantTradeNo'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null], 200);
        }

        $merchantTradeNo = (string) ($data['merchantTradeNo'] ?? '');
        if ($merchantTradeNo === '') {
            Error::log(['subject' => 'binance webhook', 'message' => 'Missing merchantTradeNo in webhook payload.', 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Missing order reference'], 422);
        }

        $donate = Donate::where('transaction_id', $merchantTradeNo)->first();
        if (! $donate) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Transaction not found. Trade No: '.$merchantTradeNo.' | Amount: '.($data['totalFee'] ?? 'unknown').' '.($data['currency'] ?? ''), 'jid' => null, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null], 200);
        }

        if ($donate->status === Donate::STATUS_SUCCESS) {
            return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null], 200);
        }

        try {
            if (empty($config['endpoint']) || empty($config['api_key']) || empty($config['api_secret'])) {
                throw new \RuntimeException('Binance Pay API credentials are not configured.');
            }

            $body = json_encode(['merchantTradeNo' => $merchantTradeNo], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($body === false) {
                throw new \RuntimeException('Unable to encode Binance Pay request.');
            }

            $requestTimestamp = (string) (int) round(microtime(true) * 1000);
            $requestNonce = Str::random(32);

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'BinancePay-Timestamp' => $requestTimestamp,
                'BinancePay-Nonce' => $requestNonce,
                'BinancePay-Certificate-SN' => trim((string) $config['api_key']),
                'BinancePay-Signature' => strtoupper(hash_hmac('sha512', $requestTimestamp."\n".$requestNonce."\n".$body."\n", trim((string) $config['api_secret']))),
            ])->connectTimeout(10)->timeout(20)->withBody($body, 'application/json')->post(rtrim((string) $config['endpoint'], '/').'/binancepay/openapi/order/query');

            $json = json_decode((string) $response->body(), true, 512, JSON_BIGINT_AS_STRING);
            if (! $response->successful() || ! is_array($json) || ($json['status'] ?? '') !== 'SUCCESS') {
                throw new \RuntimeException(trim('HTTP '.$response->status().' - '.(is_array($json) ? ($json['code'] ?? $response->status()) : $response->status()).' - '.(collect([is_array($json) ? ($json['errorMessage'] ?? null) : null, is_array($json) ? ($json['msg'] ?? null) : null, is_array($json) ? ($json['message'] ?? null) : null, is_array($json) ? ($json['errorData'] ?? null) : null])->flatten()->filter()->first() ?: trim(Str::limit((string) $response->body(), 300))), ' -'));
            }

            $order = is_array($json['data'] ?? null) ? $json['data'] : [];
        } catch (\Throwable $e) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Unable to query Binance Pay order: '.$e->getMessage().' | Trade No: '.$merchantTradeNo, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Unable to verify payment'], 500);
        }

        if (($order['status'] ?? '') !== 'PAID') {
            Error::log(['subject' => 'binance webhook', 'message' => 'Order not paid yet. Status: '.($order['status'] ?? 'missing').' | Trade No: '.$merchantTradeNo, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Payment not confirmed'], 409);
        }

        $meta = json_decode((string) $donate->desc, true);
        $meta = is_array($meta) ? $meta : [];
        $paidAmount = $order['totalFee'] ?? $order['orderAmount'] ?? null;
        if (! is_numeric($paidAmount)
            || ! is_numeric($meta['total_fee'] ?? null)
            || strtoupper((string) ($order['currency'] ?? '')) !== strtoupper((string) ($meta['currency'] ?? ''))
            || abs((float) $paidAmount - (float) $meta['total_fee']) > 0.00000001) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Invalid payment amount or currency: '.($paidAmount ?? '').' '.strtoupper((string) ($order['currency'] ?? '')).' | Expected: '.($meta['total_fee'] ?? '').' '.strtoupper((string) ($meta['currency'] ?? '')).' | Trade No: '.$merchantTradeNo, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Invalid payment amount or currency'], 422);
        }

        $user = User::where('jid', $donate->jid)->first();
        if (! $user) {
            Error::log(['subject' => 'binance webhook', 'message' => 'User not found. User ID: '.$donate->jid.' | Trade No: '.$merchantTradeNo, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'User not found'], 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'binance webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Trade No: '.$merchantTradeNo, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Game account not found'], 404);
        }

        $meta['provider_transaction_id'] = (string) ($order['transactionId'] ?? $data['transactionId'] ?? '');
        if (Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update([
            'status' => Donate::STATUS_PROCESSING,
            'desc' => json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]) !== 1) {
            if ($donate->refresh()->status === Donate::STATUS_SUCCESS) {
                return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null], 200);
            }

            Error::log(['subject' => 'binance webhook', 'message' => 'Transaction already processed. Trade No: '.$merchantTradeNo.' | User ID: '.$donate->jid, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Transaction already processed'], 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'binance webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$donate->jid.' | Trade No: '.$merchantTradeNo, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response()->json(['returnCode' => 'FAIL', 'returnMessage' => 'Failed to complete payment'], 500);
        }

        return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null], 200);
    }

    public function processPaymob(Request $request)
    {
        $config = config('donate.paymob');

        $request->validate(['price' => 'required|numeric|min:0.01']);

        $user = Auth::user();

        $package = collect($config['package'])->firstWhere('price', (float) $request->input('price'));
        if (! $package) {
            Error::log(['subject' => 'paymob process', 'message' => 'Invalid package selected. Requested price: '.$request->input('price'), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paymob' => 'Invalid package selected.'])->withInput();
        }

        $currency = strtoupper((string) ($config['currency'] ?? 'EGP'));
        $amountCents = (int) round((float) $package['price'] * 100);
        $merchantOrderId = strtoupper(str_replace('-', '', (string) Str::uuid()));

        $response = Http::withHeaders([
            'Authorization' => 'Token '.$config['secret_key'],
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->connectTimeout(10)->timeout(20)->post($config['endpoint'].'/v1/intention/', [
            'amount' => $amountCents,
            'currency' => $currency,
            'payment_methods' => collect(explode(',', (string) ($config['integration_id'] ?? '')))
                ->map(fn ($id) => trim($id))
                ->filter()
                ->map(fn ($id) => is_numeric($id) ? (int) $id : $id)
                ->values()
                ->all(),
            'items' => [[
                'name' => mb_substr($package['name'], 0, 50),
                'amount' => $amountCents,
                'description' => mb_substr($package['name'].' for '.config('app.name'), 0, 255),
                'quantity' => 1,
            ]],
            'billing_data' => [
                'apartment' => 'NA',
                'floor' => 'NA',
                'first_name' => mb_substr((string) ($user->username ?: 'Customer'), 0, 50),
                'last_name' => 'NA',
                'street' => 'NA',
                'building' => 'NA',
                'city' => 'Cairo',
                'country' => 'EG',
                'state' => 'Cairo',
                'postal_code' => 'NA',
                'phone_number' => (string) ($user->phone ?: '01000000000'),
                'email' => (string) ($user->email ?: 'customer@example.com'),
            ],
            'extras' => ['jid' => (string) $user->jid],
            'special_reference' => $merchantOrderId,
            'expiration' => 3600,
            'notification_url' => route('webhook', ['method' => 'paymob']),
            'redirection_url' => route('callback', ['method' => 'paymob']),
        ]);

        if (! $response->successful()) {
            Error::log(['subject' => 'paymob process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('detail'), $response->json('message'), $response->json('error'), $response->json('errors')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paymob' => 'Payment Failed: An error occurred'])->withInput();
        }

        $clientSecret = (string) ($response->json('client_secret') ?? '');
        $paymobOrderId = (string) ($response->json('intention_order_id') ?? $response->json('payment_keys.0.order_id') ?? '');
        $publicKey = trim((string) ($config['public_key'] ?? ''));
        $checkoutEndpoint = rtrim((string) ($config['checkout_endpoint'] ?? 'https://eg.checkout.paymob.com'), '/');

        if ($clientSecret === '' || $publicKey === '' || $checkoutEndpoint === '') {
            Error::log(['subject' => 'paymob process', 'message' => 'Payment Failed: Missing client secret/public key/checkout URL. Intention ID: '.($response->json('id') ?: 'unknown').' | Package: '.$package['name'].' ('.$package['price'].') | '.Str::limit($response->body(), 500), 'jid' => $user?->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['paymob' => 'Payment Failed: An error occurred'])->withInput();
        }

        try {
            Donate::log([
                'method' => $config['name'] ?? 'Paymob',
                'transaction_id' => $paymobOrderId !== '' ? $paymobOrderId : $merchantOrderId,
                'status' => Donate::STATUS_PENDING,
                'amount' => $package['price'],
                'type' => $package['type'],
                'value' => $package['value'],
                'desc' => json_encode([
                    'amount_cents' => $amountCents,
                    'currency' => $currency,
                    'merchant_order_id' => $merchantOrderId,
                    'order_id' => $paymobOrderId,
                    'intention_id' => (string) ($response->json('id') ?? ''),
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'jid' => $user->jid,
                'ip' => $request->ip(),
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000') {
                Error::log(['subject' => 'paymob process', 'message' => 'This payment was already processed. Order ID: '.$paymobOrderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

                return back()->withErrors(['paymob' => 'This payment was already processed.'])->withInput();
            }

            Error::log(['subject' => 'paymob process', 'message' => 'Failed to store transaction: '.$e->getMessage().' | Order ID: '.$paymobOrderId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);
            throw $e;
        }

        return redirect()->away($checkoutEndpoint.'/?'.http_build_query([
            'publicKey' => $publicKey,
            'clientSecret' => $clientSecret,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callbackPaymob(Request $request)
    {
        $data = $request->query();
        $hmac = strtolower((string) ($data['hmac'] ?? $request->input('hmac') ?? ''));
        $orderId = (string) ($data['order_id'] ?? $data['order'] ?? '');
        $donate = $orderId !== '' ? Donate::where('transaction_id', $orderId)->first() : null;

        $signed = implode('', array_map(
            fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? '' : (string) $value),
            [
                $data['amount_cents'] ?? null,
                $data['created_at'] ?? null,
                $data['currency'] ?? null,
                $data['error_occured'] ?? null,
                $data['has_parent_transaction'] ?? null,
                $data['id'] ?? null,
                $data['integration_id'] ?? null,
                $data['is_3d_secure'] ?? null,
                $data['is_auth'] ?? null,
                $data['is_capture'] ?? null,
                $data['is_refunded'] ?? null,
                $data['is_standalone_payment'] ?? null,
                $data['is_voided'] ?? null,
                $orderId,
                $data['owner'] ?? null,
                $data['pending'] ?? null,
                $data['source_data.pan'] ?? $data['source_data_pan'] ?? null,
                $data['source_data.sub_type'] ?? $data['source_data_sub_type'] ?? null,
                $data['source_data.type'] ?? $data['source_data_type'] ?? null,
                $data['success'] ?? null,
            ]
        ));

        $hmacSecret = (string) config('donate.paymob.hmac_secret', '');
        if ($hmacSecret === '' || $hmac === '' || ! hash_equals(hash_hmac('sha512', $signed, $hmacSecret), $hmac)) {
            Error::log(['subject' => 'paymob callback', 'message' => 'Invalid HMAC detected. Transaction ID: '.($data['id'] ?? 'unknown').' | Order ID: '.($orderId ?: 'unknown'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

            return redirect()->route('account.donate')->withErrors(['paymob' => 'Invalid payment response.']);
        }

        if (filter_var($data['success'] ?? false, FILTER_VALIDATE_BOOLEAN) && ! filter_var($data['pending'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return redirect()->route('account.donate')->with('success', __('Thank you! Your payment is being processed and your silk will be added once confirmed.'));
        }

        if (filter_var($data['pending'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            Error::log(['subject' => 'paymob callback', 'message' => 'Paymob callback: payment pending | Transaction ID: '.($data['id'] ?? 'unknown').' | Order ID: '.($orderId ?: 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

            return redirect()->route('account.donate')->with('info', __('Payment is pending. Your silk will be added once confirmed.'));
        }

        Error::log(['subject' => 'paymob callback', 'message' => 'Paymob callback: payment failed | Transaction ID: '.($data['id'] ?? 'unknown').' | Order ID: '.($orderId ?: 'unknown').' | Amount: '.($donate?->amount ?? 'unknown').' | Donation status: '.($donate?->status ?? 'unknown').' | User ID: '.($donate?->jid ?? Auth::user()?->jid ?? 'guest'), 'jid' => $donate?->jid ?? Auth::user()?->jid, 'ip' => request()->ip()]);

        return redirect()->route('account.donate')->withErrors(['paymob' => 'Payment failed. Please try again.']);
    }

    public function webhookPaymob(Request $request)
    {
        $payload = (string) $request->getContent();
        $data = json_decode($payload, true, 512, JSON_BIGINT_AS_STRING);

        if (! is_array($data)) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Invalid JSON payload: '.Str::limit($payload, 500), 'jid' => null, 'ip' => request()->ip()]);

            return response('Invalid payload', 400);
        }

        $obj = $data['obj'] ?? null;
        if (($data['type'] ?? '') !== 'TRANSACTION' || ! is_array($obj)) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Ignored Paymob callback type: '.((string) ($data['type'] ?? '') ?: 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('OK', 200);
        }

        $hmac = strtolower((string) ($request->query('hmac') ?? $request->input('hmac') ?? ''));
        $signed = implode('', array_map(
            fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? '' : (string) $value),
            [
                $obj['amount_cents'] ?? null,
                $obj['created_at'] ?? null,
                $obj['currency'] ?? null,
                $obj['error_occured'] ?? null,
                $obj['has_parent_transaction'] ?? null,
                $obj['id'] ?? null,
                $obj['integration_id'] ?? null,
                $obj['is_3d_secure'] ?? null,
                $obj['is_auth'] ?? null,
                $obj['is_capture'] ?? null,
                $obj['is_refunded'] ?? null,
                $obj['is_standalone_payment'] ?? null,
                $obj['is_voided'] ?? null,
                $obj['order']['id'] ?? null,
                $obj['owner'] ?? null,
                $obj['pending'] ?? null,
                $obj['source_data']['pan'] ?? null,
                $obj['source_data']['sub_type'] ?? null,
                $obj['source_data']['type'] ?? null,
                $obj['success'] ?? null,
            ]
        ));

        $hmacSecret = (string) config('donate.paymob.hmac_secret', '');
        if ($hmacSecret === '' || $hmac === '' || ! hash_equals(hash_hmac('sha512', $signed, $hmacSecret), $hmac)) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Invalid HMAC detected. Transaction ID: '.($obj['id'] ?? 'unknown').' | Order ID: '.($obj['order']['id'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('Invalid HMAC', 401);
        }

        if (
            ! filter_var($obj['success'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($obj['pending'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($obj['is_refunded'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($obj['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Unexpected transaction status. Success: '.($obj['success'] ?? 'missing').' | Pending: '.($obj['pending'] ?? 'missing').' | Refunded: '.($obj['is_refunded'] ?? 'missing').' | Voided: '.($obj['is_voided'] ?? 'missing').' | Transaction ID: '.($obj['id'] ?? 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('Not paid', 200);
        }

        $paymobOrderId = (string) ($obj['order']['id'] ?? '');
        $merchantOrderId = (string) ($obj['order']['merchant_order_id'] ?? $obj['merchant_order_id'] ?? '');
        $donate = $paymobOrderId !== '' ? Donate::where('transaction_id', $paymobOrderId)->first() : null;
        if (! $donate && $merchantOrderId !== '') {
            $donate = Donate::where('transaction_id', $merchantOrderId)->first();
        }
        if (! $donate) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Transaction not found. Order ID: '.($paymobOrderId ?: 'unknown').' | Merchant Order ID: '.($merchantOrderId ?: 'unknown'), 'jid' => null, 'ip' => request()->ip()]);

            return response('Transaction not found.', 409);
        }

        if ($donate->status === Donate::STATUS_SUCCESS) {
            return response('OK', 200);
        }

        $meta = json_decode((string) $donate->desc, true);
        $meta = is_array($meta) ? $meta : [];
        $expectedCents = (int) ($meta['amount_cents'] ?? (int) round((float) $donate->amount * 100));
        $expectedCurrency = strtoupper((string) ($meta['currency'] ?? (config('donate.paymob.currency') ?? 'EGP')));
        $paidCents = $obj['amount_cents'] ?? $obj['paid_amount_cents'] ?? null;
        if (! is_numeric($paidCents) || (int) $paidCents !== $expectedCents || strtoupper((string) ($obj['currency'] ?? '')) !== $expectedCurrency) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Invalid payment amount or currency: '.($paidCents ?? 'unknown').' '.(strtoupper((string) ($obj['currency'] ?? '')) ?: 'unknown').' | Expected: '.$expectedCents.' '.$expectedCurrency.' | Order ID: '.$paymobOrderId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount or currency', 422);
        }

        $user = User::where('jid', $donate->jid)->first();
        if (! $user) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'User not found. User ID: '.$donate->jid.' | Order ID: '.$paymobOrderId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('User not found', 404);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => 'paymob webhook', 'message' => 'Game account not found for user JID '.$user->jid.' | Order ID: '.$paymobOrderId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Game account not found.', 404);
        }

        $meta['provider_transaction_id'] = (string) ($obj['id'] ?? '');
        $meta['order_id'] = $paymobOrderId;
        $meta['merchant_order_id'] = $merchantOrderId;
        if (Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update([
            'status' => Donate::STATUS_PROCESSING,
            'desc' => json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]) !== 1) {
            if ($donate->refresh()->status === Donate::STATUS_SUCCESS) {
                return response('OK', 200);
            }

            Error::log(['subject' => 'paymob webhook', 'message' => 'Transaction already processed. Order ID: '.$paymobOrderId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Transaction already processed.', 409);
        }

        try {
            TbUser::updateSilk($tbUser->JID, $donate->type, $donate->value);
            $donate->update(['status' => Donate::STATUS_SUCCESS]);
        } catch (\Throwable $e) {
            $donate->update(['status' => Donate::STATUS_FAILED]);
            Error::log(['subject' => 'paymob webhook', 'message' => 'Failed to complete payment: '.$e->getMessage().' | User ID: '.$donate->jid.' | Order ID: '.$paymobOrderId, 'jid' => $donate->jid, 'ip' => request()->ip()]);

            return response('Failed to complete payment', 500);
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
            Error::log(['subject' => 'maxicard process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -'), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Payment Failed: An error occurred'])->withInput();
        }

        $previousErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string(trim($response->body()), \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        if ($xml === false) {
            Error::log(['subject' => 'maxicard process', 'message' => 'Invalid response from payment provider: '.Str::limit($response->body(), 500), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Invalid response from payment provider.'])->withInput();
        }

        if (trim((string) $xml->params->durum) !== 'ok' || intval(trim((string) $xml->params->siparis_no)) <= 0) {
            $providerMessage = trim((string) $xml->params->aciklama);
            if ($providerMessage === '') {
                $providerMessage = trim((string) $xml->params->durum) ?: 'An error occurred';
            }
            Error::log(['subject' => 'maxicard process', 'message' => 'Payment Failed: '.$providerMessage.' | durum: '.trim((string) $xml->params->durum).' | Order ID: '.trim((string) $xml->params->siparis_no).' | Amount: '.trim((string) $xml->params->tutar), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['maxicard' => 'Payment Failed: '.$providerMessage])->withInput();
        }

        $rawAmount = trim((string) $xml->params->tutar);
        $normalizedAmount = preg_replace('/[^0-9.,-]/', '', $rawAmount);
        if (str_contains($normalizedAmount, ',') && str_contains($normalizedAmount, '.')) {
            $normalizedAmount = str_replace('.', '', $normalizedAmount);
        }
        $providerAmount = (float) str_replace(',', '.', $normalizedAmount);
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

        $response = Http::asForm()
            ->timeout(20)
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => config('app.name').' ('.config('app.url').')',
                'api-key' => $config['api_key'],
                'api-secret' => $config['api_password'],
            ])
            ->post($config['endpoint'], [
                'epin_code' => $request->code,
                'epin_secret' => $request->password,
                'player_name' => $user->username,
                'used_ip' => $request->ip(),
            ]);

        if (! $response->successful() || $response->json('success') !== true) {
            Error::log(['subject' => 'hipocard process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -'), 'jid' => $user->jid, 'ip' => request()->ip()]);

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
        $currency = strtoupper((string) ($config['currency'] ?? 'TRY'));
        $currency = $currency === '' || $currency === 'TL' ? 'TRY' : $currency;

        $response = Http::asForm()
            ->timeout(20)
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => config('app.name').' ('.config('app.url').')',
            ])
            ->post($config['endpoint'], [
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
                    'currency' => $currency,
                    'reference_id' => $referenceId,
                    'commission_type' => $config['commission_type'],
                ],
            ]);

        if (! $response->successful() || $response->json('success') !== true) {
            Error::log(['subject' => 'hipopay process', 'message' => 'Payment Failed: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);

            return back()->withErrors(['hipopay' => 'Payment Failed: '.($response->json('message') ?? 'An error occurred')])->withInput();
        }

        if (! $response->json('data.payment_url')) {
            Error::log(['subject' => 'hipopay process', 'message' => 'Payment Failed: Missing payment URL. | API: '.trim('HTTP '.$response->status().' - '.(collect([$response->json('message'), $response->json('error_description'), $response->json('error.message'), $response->json('error')])->flatten()->filter()->first() ?: 'No error message').' - '.Str::limit(trim((string) $response->body()), 500), ' -').' | Package: '.$package['name'].' ('.$package['price'].')', 'jid' => $user->jid, 'ip' => request()->ip()]);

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
        $referenceId = $data['reference_id'] ?? $product['reference_id'] ?? $product['sku'] ?? $data['product[sku]'] ?? null;
        if (! $referenceId) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Missing payment reference. Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Missing payment reference.', 422);
        }

        $donate = Donate::where('method', 'HipoPay')->where('transaction_id', (string) $referenceId)->where('jid', $user->jid)->first();
        if (! $donate) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'No matching pending transaction. Reference ID: '.$referenceId.' | Transaction ID: '.$providerTransactionId.' | User ID: '.$user->jid.' | Amount: '.($data['payment_total'] ?? 'missing'), 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('No matching pending transaction.', 422);
        }

        $paidAmountRaw = $product['price'] ?? $data['product[price]'] ?? $data['payment_total'] ?? 0;
        $paidAmount = (float) preg_replace('/[^0-9]/', '', (string) $paidAmountRaw) / 100;
        if (abs($paidAmount - (float) $donate->amount) > 0.001) {
            Error::log(['subject' => 'hipopay webhook', 'message' => 'Invalid payment amount: '.$paidAmount.' | Expected: '.$donate->amount.' | Reference ID: '.$referenceId.' | Transaction ID: '.$providerTransactionId, 'jid' => $user->jid, 'ip' => request()->ip()]);

            return response('Invalid payment amount', 422);
        }

        if (Donate::whereKey($donate->getKey())->where('status', Donate::STATUS_PENDING)->update(['status' => Donate::STATUS_PROCESSING, 'desc' => $providerTransactionId]) !== 1) {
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
