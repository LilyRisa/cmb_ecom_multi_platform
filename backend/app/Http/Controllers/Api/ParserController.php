<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ParseDataJob;
use App\Services\Parser\ParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ParserController
 *
 * API controller for handling data parsing requests.
 * Supports both Horizon (Redis) and sync queue modes.
 *
 * HORIZON_ENABLED=true  -> Jobs go to Redis queue, processed by Horizon
 * HORIZON_ENABLED=false -> Jobs run synchronously (XAMPP/development)
 */
class ParserController extends Controller
{
    protected ParserService $parserService;

    public function __construct(ParserService $parserService)
    {
        $this->parserService = $parserService;
    }

    /**
     * Get parser status and configuration.
     *
     * @return JsonResponse
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'horizon_enabled' => $this->parserService->isHorizonEnabled(),
            'queue_connection' => $this->parserService->getQueueConnection(),
            'parser_queue' => $this->parserService->getParserQueue(),
            'parser_timeout' => $this->parserService->getParserTimeout(),
            'parser_tries' => $this->parserService->getParserTries(),
            'has_metrics' => $this->parserService->hasMetrics(),
        ]);
    }

    /**
     * Dispatch a parse job.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function dispatch(Request $request): JsonResponse
    {
        $request->validate([
            'data' => 'required|array',
        ]);

        $data = $request->input('data');

        if ($this->parserService->isHorizonEnabled()) {
            // Horizon mode: dispatch to Redis queue
            ParseDataJob::dispatch($data)->onQueue($this->parserService->getParserQueue());

            return response()->json([
                'success' => true,
                'data' => [
                    'queue' => $this->parserService->getParserQueue(),
                    'mode' => 'horizon',
                ],
            ]);
        } else {
            // Sync mode: run immediately
            ParseDataJob::dispatchSync($data);

            return response()->json([
                'success' => true,
                'data' => [
                    'mode' => 'sync',
                ],
            ]);
        }
    }

    /**
     * Dispatch multiple parse jobs in batch.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function dispatchBatch(Request $request): JsonResponse
    {
        $request->validate([
            'items' => 'required|array',
            'items.*' => 'required|array',
        ]);

        $items = $request->input('items');
        $dispatched = [];

        foreach ($items as $item) {
            if ($this->parserService->isHorizonEnabled()) {
                ParseDataJob::dispatch($item)->onQueue($this->parserService->getParserQueue());
            } else {
                ParseDataJob::dispatchSync($item);
            }

            $dispatched[] = $item;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'count' => count($dispatched),
                'mode' => $this->parserService->isHorizonEnabled() ? 'horizon' : 'sync',
            ],
        ]);
    }
}
