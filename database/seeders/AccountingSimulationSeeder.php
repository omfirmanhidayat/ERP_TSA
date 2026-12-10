<?php

namespace Database\Seeders;

use App\Services\AccountingLedger;
use App\Services\AccountingReportAccounts;
use App\Services\AccountingSimulation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingSimulationSeeder extends Seeder
{
    public function run(AccountingLedger $ledger): void
    {
        DB::transaction(function () use ($ledger) {
            DB::table('accounting_accounts')->where('code', '1100')->lockForUpdate()->firstOrFail();
            $examples = DB::table('accounting_documents')->where('is_simulation', true)->pluck('number');
            $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
            [$opening, $monthly] = AccountingSimulation::fixture();
            if ($examples->isEmpty()) {
                // Upgrade the original, journal-only example when one still exists.
                $legacy = DB::table('accounting_journals')->where('is_simulation', true)->where('source', 'simulation')->pluck('id');
                DB::table('accounting_lines')->whereIn('journal_id', $legacy)->delete();
                DB::table('accounting_journals')->whereIn('id', $legacy)->delete();
            }

            $missing = $monthly->reject(fn ($lines, string $month) => $examples->contains('SIM-INV-'.CarbonImmutable::parse($month.'-01')->format('ym').'-01'));
            $periods = $examples->isEmpty() ? $opening->groupBy('period')->merge($missing) : $missing;
            $cutoff = CarbonImmutable::parse(AccountingSimulation::TO);
            foreach ($periods as $period => $lines) {
                foreach ($lines->chunk(2)->values() as $index => $pair) {
                    $debit = $pair->first();
                    $credit = $pair->last();
                    $date = match ($period) {
                        'prior' => '2025-12-31',
                        'current' => '2026-03-31',
                        default => CarbonImmutable::parse($period.'-01')->addDays($index % ($period === $cutoff->format('Y-m') ? $cutoff->day : 27))->toDateString(),
                    };
                    $debitName = AccountingReportAccounts::CATALOG[$debit->code][1];
                    $creditName = AccountingReportAccounts::CATALOG[$credit->code][1];
                    $ledger->post(
                        ['date' => $date, 'description' => "Contoh · $debitName / $creditName", 'cash_flow' => $debit->cash_flow],
                        [[$accounts[$debit->code], $debit->debit, 0], [$accounts[$credit->code], 0, $credit->credit]],
                        $this->source($debit->code, $credit->code, $debit->cash_flow), null, simulation: true,
                    );
                }
            }

            foreach ($missing->keys() as $period) {
                $month = CarbonImmutable::parse($period.'-01');
                $index = $month->month - 4;
                $this->documents($ledger, $accounts, $month, $index, $cutoff);
                foreach ([4110 => 82_000_000, 5110 => 28_000_000, 6112 => 20_500_000] as $code => $amount) {
                    DB::table('accounting_budgets')->insert([
                        'month' => $month->toDateString(), 'account_id' => $accounts[$code],
                        'amount' => $amount + $index * 250_000, 'is_simulation' => true,
                    ]);
                }
            }
        });
    }

    private function documents(AccountingLedger $ledger, Collection $accounts, CarbonImmutable $month, int $index, CarbonImmutable $cutoff): void
    {
        $rows = [
            ['invoice', 4110, 'PT Nusantara Kabel Contoh', 'Pemasangan sambungan area utara', 73_000_000 + $index * 4_000_000, 7_300_000, 'full'],
            ['invoice', 4120, 'PT Akses Meranti Contoh', 'Pemeliharaan jaringan bulanan', 34_000_000 + $index * 900_000, 3_400_000, 'partial'],
            ['invoice', 4160, 'CV Sinyal Bahari Contoh', 'Penanganan gangguan jaringan', 5_000_000 + $index * 200_000, 500_000, 'open'],
            ['bill', 1300, 'CV Material Angkasa Contoh', 'Pembelian material proyek', 18_900_000 + $index * 900_000, 1_890_000, 'partial'],
            ['bill', 5110, 'CV Lapangan Pertiwi Contoh', 'Jasa mandor instalasi', 23_000_000 + $index * 1_300_000, 2_300_000, 'full'],
            ['bill', 6118, 'CV Gudang Pesisir Contoh', 'Beban gudang proyek', 2_250_000, 225_000, 'open'],
        ];
        if (in_array($index, [5, 8], true)) {
            $rows[] = ['invoice', 4140, 'CV Sinyal Bahari Contoh', 'Pemasangan box sambungan', 4_500_000, 450_000, 'draft'];
            $rows[] = ['bill', 6124, 'CV Mitra Analitik Contoh', 'Jasa pemeriksaan pembukuan', 3_000_000, 300_000, 'draft'];
        }

        foreach ($rows as $offset => [$kind, $code, $party, $description, $amount, $tax, $state]) {
            $date = $month->addDays($offset + 2)->min($cutoff);
            if ($month->isSameMonth($cutoff)) {
                $amount = (int) round($amount * 0.26);
                $tax = (int) round($tax * 0.26);
            }
            $number = sprintf('SIM-%s-%s-%02d', $kind === 'invoice' ? 'INV' : 'BILL', $month->format('ym'), $offset + 1);
            $id = DB::table('accounting_documents')->insertGetId([
                'kind' => $kind, 'number' => $number, 'party' => $party,
                'reference' => 'CONTOH-'.$month->format('ym').'-'.($offset + 1),
                'description' => $description, 'date' => $date->toDateString(),
                'due_date' => $date->addDays($offset === 5 ? 45 : 20)->toDateString(),
                'account_id' => $accounts[$code], 'amount' => $amount, 'tax' => $tax,
                'is_simulation' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($state === 'draft') {
                continue;
            }

            $ledger->postDocument($id, null);
            if (! in_array($state, ['full', 'partial'], true)) {
                continue;
            }

            $settledOn = $date->addDays(11)->min($cutoff);
            $bank = $accounts[$kind === 'invoice' ? 1112 : 1111];
            $ledger->settle($id, [
                'date' => $settledOn->toDateString(), 'account_id' => $bank,
                'amount' => $state === 'full' ? $amount + $tax : intdiv($amount + $tax, 2),
            ], null);

            if ($state === 'full') {
                $settlement = DB::table('accounting_journals')->where('document_id', $id)->where('source', 'settlement')->value('id');
                DB::table('accounting_lines')->where('journal_id', $settlement)->where('account_id', $bank)->update([
                    'cleared_on' => $settledOn->addDay()->min($cutoff)->toDateString(), 'statement_reference' => 'RK-'.$number,
                ]);
            }
        }
    }

    private function source(string $debit, string $credit, ?string $flow): string
    {
        $groups = [AccountingReportAccounts::CATALOG[$debit][0], AccountingReportAccounts::CATALOG[$credit][0]];

        return match (true) {
            $flow === 'financing' || in_array('capital', $groups, true) || in_array('long-debt', $groups, true) => 'debt-equity',
            in_array('fixed-cost', $groups, true) || in_array('depreciation', $groups, true) => 'fixed-assets',
            in_array('inventory', $groups, true) => 'inventory',
            in_array('current-debt', $groups, true) || in_array('current-assets', $groups, true) || in_array('receivables', $groups, true) || in_array('other-assets', $groups, true) => 'accruals',
            $groups === ['cash', 'cash'] => 'transfer',
            default => 'income-cost',
        };
    }
}
