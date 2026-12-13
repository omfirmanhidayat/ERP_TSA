<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a work order, ticket, preventive visit, or dismantle order on IKR, Maintenance, and Dismantle
 * contracts: it arrives in the inbox, is validated and dispatched, worked and closed with evidence, then checked by
 * QC, which approves it or sends it back for rework. Every step is kept in the order's history.
 */
class ProjectOrders
{
    /** @var array<string, string> */
    public const BILLING_MODELS = [
        'per_wo' => 'Per WO',
        'per_term' => 'Per termin',
        'per_ticket' => 'Per tiket',
        'flat_active' => 'Flat per pelanggan aktif',
    ];

    /** @var array<string, string> */
    public const DEFAULT_BILLING = ['nro' => 'per_term', 'ikr' => 'per_wo', 'maintenance' => 'per_ticket', 'dismantle' => 'per_wo'];

    /** @var array<string, string> */
    public const RATE_KINDS = ['install' => 'Pasang baru', 'ticket' => 'Tiket gangguan', 'preventive' => 'Preventive maintenance', 'dismantle' => 'Dismantle', 'other' => 'Lainnya'];

    /** @var array<string, string> */
    public const PHOTO_KINDS = [
        'house' => 'Depan rumah / lokasi',
        'odp' => 'ODP & port',
        'route' => 'Jalur kabel',
        'ont' => 'ONT & SN',
        'power' => 'Hasil ukur redaman',
        'speedtest' => 'Speedtest',
        'before' => 'Sebelum perbaikan',
        'after' => 'Sesudah perbaikan',
        'device' => 'Perangkat ditarik',
        'ba' => 'BA / tanda tangan pelanggan',
    ];

    /** @var array<string, list<string>> */
    public const DEFAULT_PHOTOS = [
        'install' => ['house', 'odp', 'route', 'ont', 'power', 'ba'],
        'ticket' => ['before', 'after', 'power'],
        'preventive' => ['before', 'after'],
        'dismantle' => ['house', 'device', 'ba'],
        'other' => [],
    ];

    /** @var array<string, string> */
    public const SCOPES = ['customer' => 'Pelanggan', 'network' => 'Jaringan'];

    /** @var array<string, string> */
    public const DEVICE_STATUSES = ['pending' => 'Belum ditarik', 'retrieved' => 'Berhasil', 'failed' => 'Gagal', 'lost' => 'Hilang', 'damaged' => 'Rusak'];

    /** @var array<string, string> */
    public const SALVAGE_CONDITIONS = ['good' => 'Layak pakai', 'damaged' => 'Rusak', 'scrap' => 'Scrap'];

    /** @var array<string, string> */
    public const SALVAGE_DESTINATIONS = ['isp' => 'Dikembalikan ke ISP', 'stock' => 'Masuk stok gudang', 'scrap' => 'Scrap'];

    /** @var array<string, string> */
    public const ACTIONS = [
        'created' => 'Dibuat', 'imported' => 'Diimpor', 'validated' => 'Divalidasi', 'dispatched' => 'Dijadwalkan', 'started' => 'Mulai dikerjakan',
        'pending' => 'Pending', 'rescheduled' => 'Dijadwal ulang', 'submitted' => 'Closing teknisi', 'approved' => 'Lulus QC', 'rejected' => 'Ditolak QC',
        'cancelled' => 'Dibatalkan', 'reopened' => 'Dibuka kembali', 'failed_visit' => 'Kunjungan gagal', 'completed' => 'Ditandai selesai', 'updated' => 'Diubah',
    ];

    /**
     * Which statuses each step starts from and where it leads.
     *
     * @var array<string, array{0: list<string>, 1: string}>
     */
    public const STEPS = [
        'validate' => [['inbox'], 'open'],
        'dispatch' => [['open', 'pending'], 'open'],
        'start' => [['open', 'rejected'], 'in_progress'],
        'pending' => [['open', 'in_progress'], 'pending'],
        'reschedule' => [['pending', 'open'], 'open'],
        'submit' => [['open', 'in_progress', 'rejected'], 'submitted'],
        'approve' => [['submitted'], 'done'],
        'reject' => [['submitted'], 'rejected'],
        'cancel' => [['inbox', 'open', 'in_progress', 'pending', 'rejected'], 'cancelled'],
        'reopen' => [['done'], 'in_progress'],
    ];

    public static function billingModel(Project $project): string
    {
        return $project->billing_model ?? self::DEFAULT_BILLING[ProjectWorkflow::of($project)];
    }

    /** @return list<string> */
    public static function requiredPhotos(?object $rate, string $type): array
    {
        $kind = $rate->kind ?? match ($type) {
            'maintenance' => 'ticket',
            'install', 'preventive', 'dismantle' => $type,
            default => 'other',
        };
        $chosen = $rate && $rate->required_photos ? json_decode($rate->required_photos, true) : null;

        return is_array($chosen) ? array_values(array_intersect(array_keys(self::PHOTO_KINDS), $chosen)) : self::DEFAULT_PHOTOS[$kind] ?? [];
    }

    /**
     * Moves an order one step and records it in the history. Returns the new status.
     *
     * @param  array<string, mixed>  $changes
     */
    public function step(object $order, string $step, ?int $userId, array $changes = [], ?string $note = null, array $event = []): string
    {
        [$from, $to] = self::STEPS[$step];
        if (! in_array($order->status, $from, true)) {
            throw ValidationException::withMessages(['order' => 'Order '.$order->number.' berstatus '.(ProjectFieldWork::ORDER_STATUSES[$order->status] ?? $order->status).' sehingga tidak bisa '.mb_strtolower(self::STEP_LABELS[$step]).'.']);
        }
        $now = now();
        $changes += match ($step) {
            'validate' => ['validated_at' => $now],
            'dispatch' => ['dispatched_at' => $now],
            'start' => ['responded_at' => $order->responded_at ?? $now],
            'pending' => ['hold_reason' => $note],
            'reschedule' => ['reschedule_count' => $order->reschedule_count + 1, 'hold_reason' => null],
            'submit' => ['submitted_at' => $now, 'responded_at' => $order->responded_at ?? $now],
            'approve' => ['completed_at' => $order->submitted_at ?? $now, 'completed_on' => CarbonImmutable::parse($order->submitted_at ?? $now)->toDateString(), 'qc_note' => $note],
            'reject' => ['reject_count' => $order->reject_count + 1, 'qc_note' => $note],
            'cancel' => ['hold_reason' => $note],
            'reopen' => ['reopen_count' => $order->reopen_count + 1, 'completed_at' => null, 'completed_on' => null, 'submitted_at' => null],
        };
        DB::table('project_field_orders')->where('id', $order->id)->update($changes + ['status' => $to, 'updated_at' => $now]);
        $this->record($order->id, self::STEP_ACTIONS[$step], $to, $userId, $note, $event);

        return $to;
    }

    /** @var array<string, string> */
    public const STEP_LABELS = [
        'validate' => 'Validasi', 'dispatch' => 'Dispatch', 'start' => 'Mulai', 'pending' => 'Pending', 'reschedule' => 'Jadwal ulang', 'submit' => 'Closing',
        'approve' => 'Lulus QC', 'reject' => 'Tolak', 'cancel' => 'Batalkan', 'reopen' => 'Buka kembali',
    ];

    /** @var array<string, string> */
    private const STEP_ACTIONS = [
        'validate' => 'validated', 'dispatch' => 'dispatched', 'start' => 'started', 'pending' => 'pending', 'reschedule' => 'rescheduled', 'submit' => 'submitted',
        'approve' => 'approved', 'reject' => 'rejected', 'cancel' => 'cancelled', 'reopen' => 'reopened',
    ];

    /** @param  array<string, mixed>  $extra */
    public function record(int $orderId, string $action, ?string $status, ?int $userId, ?string $note = null, array $extra = []): void
    {
        DB::table('project_order_events')->insert([
            'project_field_order_id' => $orderId, 'action' => $action, 'status' => $status, 'note' => $note, 'user_id' => $userId, 'created_at' => now(),
        ] + array_intersect_key($extra, array_flip(['latitude', 'longitude', 'photo_path'])));
    }

    /**
     * Evidence the order still lacks before QC: required photo kinds not uploaded and readings not filled.
     *
     * @return list<string>
     */
    public function missingEvidence(object $order, ?object $rate): array
    {
        $have = DB::table('project_order_photos')->where('project_field_order_id', $order->id)->distinct()->pluck('kind')->all();
        $missing = array_map(fn (string $kind) => 'Foto '.mb_strtolower(self::PHOTO_KINDS[$kind]), array_diff(self::requiredPhotos($rate, $order->type), $have));
        if ($order->type === 'install') {
            foreach (['ont_serial' => 'SN ONT', 'attenuation' => 'Redaman', 'latitude' => 'Koordinat'] as $field => $label) {
                if ($order->{$field} === null || $order->{$field} === '') {
                    $missing[] = $label;
                }
            }
        }
        if ($order->type === 'dismantle' && DB::table('project_order_devices')->where('project_field_order_id', $order->id)->where('status', 'pending')->exists()) {
            $missing[] = 'Status perangkat yang ditarik';
        }

        return array_values($missing);
    }

    /** @return Collection<int, object> */
    public function history(int $orderId): Collection
    {
        return DB::table('project_order_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.project_field_order_id', $orderId)->orderBy('e.id')->get(['e.*', 'u.name as user_name']);
    }
}
