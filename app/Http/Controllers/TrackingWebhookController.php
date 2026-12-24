<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Tracking17TrackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TrackingWebhookController extends Controller
{
    public function __invoke(Request $request, Tracking17TrackService $tracking)
    {
        $body = $request->getContent();
        if (! $tracking->verifyWebhookSignature($body, $request->header('sign'))) {
            return response()->json(['message' => 'Signature webhook tidak valid.'], 401);
        }

        $payload = $request->json()->all();
        if (($payload['event'] ?? null) !== 'TRACKING_UPDATED') {
            return response()->noContent();
        }

        $details = $payload['data'] ?? null;
        if (! is_array($details)) {
            return response()->json(['message' => 'Data webhook pelacakan tidak valid.'], 422);
        }

        $details = array_is_list($details) ? $details : [$details];
        foreach ($details as $detail) {
            if (! is_array($detail) || ! is_string($detail['tag'] ?? null) || ! is_string($detail['number'] ?? null)) {
                return response()->json(['message' => 'Data webhook pelacakan tidak valid.'], 422);
            }

            $order = Order::query()
                ->where('public_id', $detail['tag'])
                ->where('tracking_number', $detail['number'])
                ->where('fulfillment_method', 'courier')
                ->first();

            if (! $order) {
                Log::notice('Webhook 17TRACK tidak cocok dengan pesanan aktif.', [
                    'tracking_tag' => $detail['tag'],
                ]);

                continue;
            }

            $order->update([
                'tracking_data' => $tracking->normalize($detail),
                'tracking_synced_at' => now(),
                'tracking_registered_at' => $order->tracking_registered_at ?? now(),
            ]);
        }

        return response()->noContent();
    }
}
