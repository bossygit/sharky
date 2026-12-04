<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Commerce\Application\PaymentWebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PaymentWebhookController extends Controller
{
    public function __construct(private PaymentWebhookProcessor $processor) {}

    public function airtel(Request $request): JsonResponse
    {
        return $this->respond($this->processor->process('airtel_money', $request));
    }

    public function mtn(Request $request): JsonResponse
    {
        return $this->respond($this->processor->process('mtn_momo', $request));
    }

    /** @param  array{http:int, outcome:string}  $result */
    private function respond(array $result): JsonResponse
    {
        return response()->json(['ok' => $result['http'] < 400, 'outcome' => $result['outcome']], $result['http']);
    }
}
