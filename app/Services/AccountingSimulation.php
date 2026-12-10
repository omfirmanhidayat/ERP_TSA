<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingSimulation
{
    public const TO = '2026-12-08';

    public static function fixture(): array
    {
        $opening = self::lines('prior', [
            [1111, 3110, 450_000_000, 'financing'],
            [1510, 1111, 65_000_000, 'investing'],
            [1520, 1111, 31_000_000, 'investing'],
            [1530, 1111, 24_000_000, 'investing'],
            [1540, 2200, 49_000_000],
            [1112, 4100, 28_000_000, 'operating'],
        ])->concat(self::lines('current', [
            [1101, 1111, 6_000_000],
            [1102, 1111, 3_500_000],
            [1410, 1111, 12_000_000, 'operating'],
            [1420, 1111, 6_000_000, 'operating'],
            [1700, 1111, 20_000_000, 'investing'],
            [1112, 3120, 18_000_000, 'financing'],
            [6112, 2140, 13_000_000],
        ]));

        $monthly = collect();
        for ($i = 1; $i <= 9; $i++) {
            $month = sprintf('2026-%02d', $i + 3);
            $monthly[$month] = self::lines($month, [
                [1112, 4140, 5_000_000 + $i * 800_000, 'operating'],
                [4190, 1112, 800_000 + $i * 75_000, 'operating'],
                [1210, 1111, 1_200_000, 'operating'],
                [1300, 1111, 1_800_000 + $i * 90_000, 'operating'],
                [5112, 1300, 16_000_000 + $i * 1_100_000],
                [5116, 2110, 2_200_000],
                [6112, 2140, 17_000_000 + $i * 600_000],
                [2140, 1111, 15_000_000 + $i * 500_000, 'operating'],
                [6119, 2121, 620_000 + $i * 20_000],
                [6120, 1410, 1_400_000],
                [6128, 1420, 450_000],
                [6121, 1591, 950_000],
                [6122, 1592, 520_000],
                [6123, 1593, 420_000],
                [5122, 1594, 700_000],
                [6111, 1101, 280_000 + $i * 35_000, 'operating'],
                [6126, 1112, 85_000, 'operating'],
                [1112, 7100, 125_000 + $i * 13_000, 'operating'],
                [8100, 1111, 190_000 + $i * 50_000, 'operating'],
                [2200, 1111, 2_100_000, 'financing'],
                [1111, 1101, 90_000],
                ...($i === 3 ? [[1540, 1111, 18_500_000, 'investing'], [1111, 2210, 25_000_000, 'financing']] : []),
            ], $i === 9 ? 0.26 : 1);
        }

        return [$opening, $monthly];
    }

    public static function clear(): int
    {
        return DB::transaction(function () {
            DB::table('accounting_accounts')->where('code', '1100')->lockForUpdate()->firstOrFail();
            [$documents, $journals] = self::deletableEntries();
            $linesRemoved = DB::table('accounting_lines')->whereIn('journal_id', $journals)->delete();

            return $linesRemoved
                + DB::table('accounting_journals')->whereIn('id', $journals)->delete()
                + DB::table('accounting_documents')->whereIn('id', $documents)->delete()
                + DB::table('accounting_budgets')->where('is_simulation', true)->delete();
        });
    }

    public static function cleanupCounts(): array
    {
        [$documents, $journals] = self::deletableEntries();
        $budgets = DB::table('accounting_budgets')->where('is_simulation', true)->count();
        $total = DB::table('accounting_documents')->where('is_simulation', true)->count()
            + DB::table('accounting_journals')->where('is_simulation', true)->count() + $budgets;

        return [$total, $documents->count() + $journals->count() + $budgets];
    }

    private static function deletableEntries(): array
    {
        $linkedJournals = DB::table('accounting_lines')->join('accounting_asset_links', 'accounting_asset_links.accounting_line_id', '=', 'accounting_lines.id')
            ->select('accounting_lines.journal_id');
        $disposals = DB::table('accounting_asset_disposals')->whereNotNull('journal_id')->select('journal_id');
        $protectedDocuments = DB::table('accounting_journals')->whereNotNull('document_id')
            ->where(fn ($query) => $query->where('is_simulation', false)->orWhereIn('id', $linkedJournals)->orWhereIn('id', $disposals))
            ->select('document_id');
        $documents = DB::table('accounting_documents')->where('is_simulation', true)->whereNotIn('id', $protectedDocuments)->pluck('id');
        $journals = DB::table('accounting_journals')->where('is_simulation', true)->whereNotIn('id', $linkedJournals)->whereNotIn('id', $disposals)
            ->where(fn ($query) => $query->whereNull('document_id')->orWhereIn('document_id', $documents))->pluck('id');

        return [$documents, $journals];
    }

    private static function lines(string $period, array $postings, float $scale = 1): Collection
    {
        return collect($postings)->flatMap(function (array $posting) use ($period, $scale) {
            [$debit, $credit, $amount] = $posting;
            $amount = (int) round($amount * $scale);
            $context = ['period' => $period, 'cash_flow' => $posting[3] ?? null];

            return [
                (object) ($context + ['code' => (string) $debit, 'debit' => $amount, 'credit' => 0]),
                (object) ($context + ['code' => (string) $credit, 'debit' => 0, 'credit' => $amount]),
            ];
        });
    }
}
