<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StoreProfile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncService
{
    protected string $serverUrl;

    protected string $apiToken;

    protected string $branchId;

    protected int $timeout;

    protected SyncBatchApplier $applier;

    public function __construct(?SyncBatchApplier $applier = null)
    {
        $this->applier = $applier ?? new SyncBatchApplier;
        $this->refreshConfig();
    }

    public function refreshConfig(): void
    {
        $resolved = StoreProfile::resolveSyncConfig();

        $this->serverUrl = $resolved['server_url'];
        $this->apiToken = $resolved['api_token'];
        $this->branchId = $resolved['branch_id'];
        $this->timeout = (int) config('sync.timeout', 15);
    }

    /**
     * Check if the central sync server is reachable and token is valid.
     *
     * @return array{success: bool, message: string, server_time: ?string}
     */
    public function ping(?int $timeout = null): array
    {
        $this->refreshConfig();

        if ($this->isSelfLoopbackRequest()) {
            return [
                'success' => false,
                'message' => 'Perangkat ini adalah Server Pusat (sinkronisasi dilakukan dari Desktop App).',
                'server_time' => null,
            ];
        }

        try {
            $response = Http::timeout($timeout ?? $this->timeout)
                ->withToken($this->apiToken)
                ->acceptJson()
                ->get("{$this->serverUrl}/api/sync/ping");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => $response->json('message', 'Server is online.'),
                    'server_time' => $response->json('server_time'),
                ];
            }

            return [
                'success' => false,
                'message' => 'Server returned HTTP '.$response->status().': '.$response->body(),
                'server_time' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Cannot connect to server: '.$e->getMessage(),
                'server_time' => null,
            ];
        }
    }

    /**
     * Push unsynced sales from local desktop database to central server.
     *
     * @return array{success: bool, count: int, message: string}
     */
    public function pushSales(int $limit = 50): array
    {
        $this->refreshConfig();

        if ($this->isSelfLoopbackRequest()) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'Perangkat ini adalah Server Pusat (sinkronisasi dilakukan dari Desktop App).',
            ];
        }

        $unsyncedSales = Sale::whereNull('synced_at')
            ->with(['items', 'kasir:id,email'])
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get();

        if ($unsyncedSales->isEmpty()) {
            return [
                'success' => true,
                'count' => 0,
                'message' => 'No pending sales to sync.',
            ];
        }

        $payload = [
            'branch_id' => $this->branchId,
            'sales' => $unsyncedSales->map(fn (Sale $sale): array => $this->applier->mapSaleToPayload($sale))->toArray(),
        ];

        try {
            $response = Http::timeout($this->timeout)
                ->withToken($this->apiToken)
                ->acceptJson()
                ->post("{$this->serverUrl}/api/sync/sales", $payload);

            if ($response->successful()) {
                $syncedIds = $response->json('synced_ids', []);

                Sale::whereIn('id', $syncedIds)->update(['synced_at' => now()]);

                return [
                    'success' => true,
                    'count' => count($syncedIds),
                    'message' => count($syncedIds).' sales successfully synced to cloud.',
                ];
            }

            return [
                'success' => false,
                'count' => 0,
                'message' => 'Sync failed: HTTP '.$response->status().' - '.$response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('Sync push sales error: '.$e->getMessage());

            return [
                'success' => false,
                'count' => 0,
                'message' => 'Connection error while pushing sales: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Push master, shift, purchase, return, payroll, and expense records to central server.
     *
     * @return array{success: bool, counts: array<string, int>, message: string}
     */
    public function pushAllOperational(): array
    {
        $this->refreshConfig();

        if ($this->isSelfLoopbackRequest()) {
            return [
                'success' => false,
                'counts' => [],
                'sales_count' => 0,
                'message' => 'Perangkat ini adalah Server Pusat (sinkronisasi dilakukan dari Desktop App).',
            ];
        }

        $payload = $this->applier->exportPayload(
            since: null,
            onlyUnsyncedSales: true,
            branchId: $this->branchId
        );

        try {
            $response = Http::timeout($this->timeout)
                ->withToken($this->apiToken)
                ->acceptJson()
                ->post("{$this->serverUrl}/api/sync/batch", $payload);

            if ($response->successful()) {
                $counts = $response->json('counts', []);
                $syncedSaleIds = $response->json('synced_sale_ids', []);

                if (! empty($syncedSaleIds)) {
                    Sale::whereIn('id', $syncedSaleIds)->update(['synced_at' => now()]);
                }

                return [
                    'success' => true,
                    'counts' => $counts,
                    'sales_count' => count($syncedSaleIds),
                    'message' => 'Batch operational data synced successfully.',
                ];
            }

            return [
                'success' => false,
                'counts' => [],
                'sales_count' => 0,
                'message' => 'Batch sync failed: HTTP '.$response->status().' - '.$response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('Sync batch error: '.$e->getMessage());

            return [
                'success' => false,
                'counts' => [],
                'sales_count' => 0,
                'message' => 'Connection error during batch sync: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Pull updated products, categories, master tables, and operational records from central server into local database.
     *
     * @return array{success: bool, count: int, message: string}
     */
    public function pullCatalog(?string $since = null): array
    {
        $this->refreshConfig();

        if ($this->isSelfLoopbackRequest()) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'Perangkat ini adalah Server Pusat (sinkronisasi dilakukan dari Desktop App).',
            ];
        }

        try {
            $query = $since ? ['since' => $since] : [];

            $response = Http::timeout($this->timeout)
                ->withToken($this->apiToken)
                ->acceptJson()
                ->get("{$this->serverUrl}/api/sync/catalog", $query);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'count' => 0,
                    'message' => 'Failed to pull catalog: HTTP '.$response->status(),
                ];
            }

            $pendingProductIds = Sale::whereNull('synced_at')
                ->join('sale_items', 'sales.id', '=', 'sale_items.sale_id')
                ->pluck('sale_items.product_id')
                ->unique()
                ->values()
                ->all();

            $payload = $response->json();
            if (! is_array($payload)) {
                $payload = [];
            }

            $applied = $this->applier->apply(
                $payload,
                deductStockOnNewSales: false,
                protectedStockProductIds: $pendingProductIds
            );

            $count = $applied['counts']['products'] ?? Product::count();

            return [
                'success' => true,
                'count' => $count,
                'message' => "Successfully updated {$count} products from server.",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'Connection error while pulling catalog: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Execute full two-way sync: push operational dependencies, push sales, then pull catalog & transactions.
     *
     * @return array{success: bool, batch: array<string, mixed>, sales: array<string, mixed>, catalog: array<string, mixed>, message: string}
     */
    public function syncAll(): array
    {
        $batch = $this->pushAllOperational();
        $totalSales = (int) ($batch['sales_count'] ?? 0);
        $sales = ['success' => true, 'count' => $totalSales, 'message' => ''];

        if ($batch['success']) {
            do {
                $res = $this->pushSales(200);
                if (! $res['success']) {
                    $sales = $res;
                    break;
                }
                $totalSales += $res['count'];
                $sales['count'] = $totalSales;
            } while ($res['count'] === 200);
        }

        if (! $batch['success'] || ! $sales['success']) {
            return [
                'success' => false,
                'batch' => $batch,
                'sales' => $sales,
                'catalog' => [
                    'success' => false,
                    'count' => 0,
                    'message' => 'Pull dilewati karena proses push gagal.',
                ],
                'message' => trim($batch['message'].' '.$sales['message']),
            ];
        }

        $catalog = $this->pullCatalog();

        $success = $catalog['success'];

        return [
            'success' => $success,
            'batch' => $batch,
            'sales' => $sales,
            'catalog' => $catalog,
            'message' => $success
                ? "Sinkronisasi selesai: {$totalSales} transaksi dikirim, {$catalog['count']} produk diperbarui."
                : trim($batch['message'].' '.$sales['message'].' '.$catalog['message']),
        ];
    }

    protected function isSelfLoopbackRequest(): bool
    {
        if (config('nativephp-internal.running') || (app()->runningInConsole() && ! app()->runningUnitTests()) || ! app()->bound('request')) {
            return false;
        }

        $current = parse_url(request()->getSchemeAndHttpHost());
        $target = parse_url($this->serverUrl);
        if (! is_array($current) || ! is_array($target)) {
            return false;
        }

        $localHosts = ['127.0.0.1', 'localhost'];
        $currentHost = strtolower((string) ($current['host'] ?? ''));
        $targetHost = strtolower((string) ($target['host'] ?? ''));
        $sameHost = $currentHost === $targetHost
            || (in_array($currentHost, $localHosts, true) && in_array($targetHost, $localHosts, true));

        $currentPort = (int) ($current['port'] ?? (($current['scheme'] ?? 'http') === 'https' ? 443 : 80));
        $targetPort = (int) ($target['port'] ?? (($target['scheme'] ?? 'http') === 'https' ? 443 : 80));

        return $sameHost && $currentPort === $targetPort;
    }
}
