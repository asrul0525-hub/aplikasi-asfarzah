<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\CashierDutyLog;
use App\Models\OrderAuditLog;
use App\Services\OwnerReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerAuditController extends Controller
{
    private const MAX_ENTRIES = 300;

    private const ACTION_LABELS = [
        'cashier_duty_started' => 'Mulai Shift Kasir Jaga',
        'cashier_duty_switched' => 'Pergantian Kasir Jaga',
        'kitchen_ticket_reprinted' => 'Cetak Ulang Dapur',
        'fallback_non_cash_confirmed' => 'Pembayaran Non-Tunai Cadangan',
        'order_refunded_partial' => 'Refund Parsial',
        'order_refunded_full' => 'Pembatalan & Refund Penuh',
        'owner_transfer_refund_paid' => 'Konfirmasi Transfer Refund Owner',
        'cashier_day_closed' => 'Tutup Kasir Harian',
        'account_password_updated' => 'Perubahan Sandi Akun',
        'midtrans_late_settlement_ignored' => 'Settlement Terlambat Diabaikan',
    ];

    public function __construct(
        private readonly OwnerReportService $reportService,
    ) {}

    public function index(Request $request): Response
    {
        $range = $this->reportService->resolveDateRange(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null,
            is_string($request->query('preset')) ? $request->query('preset') : null,
            7
        );

        $rawKind = is_string($request->query('kind')) ? $request->query('kind') : 'all';
        $kind = in_array($rawKind, ['all', 'order_audit', 'cashier_duty'], true) ? $rawKind : 'all';

        $actionFilter = is_string($request->query('action')) ? trim($request->query('action')) : 'all';
        if ($actionFilter === '') {
            $actionFilter = 'all';
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $entries = [];
        $totalCount = 0;

        if ($kind === 'all' || $kind === 'order_audit') {
            $auditBaseQuery = OrderAuditLog::query()
                ->whereBetween('created_at', [$range['from'], $range['to']]);

            if ($actionFilter !== 'all') {
                $auditBaseQuery->where('action', $actionFilter);
            }

            $totalCount += (clone $auditBaseQuery)->count();

            $auditLogs = $auditBaseQuery
                ->with(['order:id,order_code,queue_number', 'actor:id,name'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::MAX_ENTRIES)
                ->get();

            foreach ($auditLogs as $log) {
                $entries[] = [
                    'id' => 'audit-'.$log->id,
                    'kind' => 'order_audit',
                    'action' => $log->action,
                    'action_label' => self::ACTION_LABELS[$log->action] ?? $log->action,
                    'timestamp' => $log->created_at?->toIso8601String(),
                    'sort_ts' => $log->created_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $log->id,
                    'actor_name' => $log->actor?->name,
                    'cashier_name_snapshot' => $log->cashier_name_snapshot,
                    'order_code' => $log->order?->order_code,
                    'queue_number' => $log->order?->queue_number,
                    'reason' => $log->reason,
                    'metadata' => $log->metadata,
                ];
            }
        }

        if (($kind === 'all' || $kind === 'cashier_duty')
            && ($actionFilter === 'all' || $actionFilter === 'cashier_duty_started')
        ) {
            $dutyBaseQuery = CashierDutyLog::query()
                ->whereBetween('started_at', [$range['from'], $range['to']]);

            $totalCount += (clone $dutyBaseQuery)->count();

            $dutyLogs = $dutyBaseQuery
                ->with('user:id,name')
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->limit(self::MAX_ENTRIES)
                ->get();

            foreach ($dutyLogs as $duty) {
                $reason = $duty->ended_at
                    ? "Kasir jaga {$duty->cashier_name} bertugas hingga ".$duty->ended_at->copy()->setTimezone($timezone)->format('H:i').' WIB'
                    : "Kasir jaga {$duty->cashier_name} mulai bertugas";

                $entries[] = [
                    'id' => 'duty-'.$duty->id,
                    'kind' => 'cashier_duty',
                    'action' => 'cashier_duty_started',
                    'action_label' => self::ACTION_LABELS['cashier_duty_started'],
                    'timestamp' => $duty->started_at?->toIso8601String(),
                    'sort_ts' => $duty->started_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $duty->id,
                    'actor_name' => $duty->user?->name,
                    'cashier_name_snapshot' => $duty->cashier_name,
                    'order_code' => null,
                    'queue_number' => null,
                    'reason' => $reason,
                    'metadata' => [
                        'cashier_name' => $duty->cashier_name,
                        'started_at' => $duty->started_at?->toIso8601String(),
                        'ended_at' => $duty->ended_at?->toIso8601String(),
                    ],
                ];
            }
        }

        usort($entries, static function (array $left, array $right): int {
            if ($left['sort_ts'] !== $right['sort_ts']) {
                return $right['sort_ts'] <=> $left['sort_ts'];
            }

            if ($left['sort_id'] !== $right['sort_id']) {
                return $right['sort_id'] <=> $left['sort_id'];
            }

            return strcmp((string) $right['id'], (string) $left['id']);
        });

        $logs = array_map(static function (array $entry): array {
            unset($entry['sort_ts'], $entry['sort_id']);

            return $entry;
        }, array_slice($entries, 0, self::MAX_ENTRIES));

        $truncated = $totalCount > count($logs);

        $distinctAuditActions = OrderAuditLog::query()
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->distinct()
            ->pluck('action')
            ->all();

        $actionKeys = array_values(array_unique(array_merge(
            array_keys(self::ACTION_LABELS),
            $distinctAuditActions
        )));

        $availableActions = array_map(static fn (string $key): array => [
            'value' => $key,
            'label' => self::ACTION_LABELS[$key] ?? $key,
        ], $actionKeys);

        return Inertia::render('Owner/AuditLogs', [
            'logs' => $logs,
            'totalCount' => $totalCount,
            'truncated' => $truncated,
            'availableActions' => $availableActions,
            'filters' => [
                'from' => $range['from_str'],
                'to' => $range['to_str'],
                'preset' => $range['preset'],
                'kind' => $kind,
                'action' => $actionFilter,
            ],
        ]);
    }
}
