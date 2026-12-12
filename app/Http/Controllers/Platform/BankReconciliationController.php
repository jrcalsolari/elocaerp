<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\FinancialTitle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BankReconciliationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Platform/BankReconciliation/Index');
    }

    public function importOfx(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $content = file_get_contents($request->file('file')->getRealPath()) ?: '';
        $transactions = $this->parseOfxTransactions($content);
        $matches = $this->matchTransactions($transactions);

        return redirect()->route('platform.bank-reconciliation.index')->with([
            'ofxResult' => [
                'transactions' => $transactions,
                'matches' => $matches,
            ],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseOfxTransactions(string $content): array
    {
        $transactions = [];

        if (preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/is', $content, $blocks)) {
            foreach ($blocks[1] as $block) {
                $transactions[] = [
                    'type' => $this->ofxTag($block, 'TRNTYPE'),
                    'date' => $this->parseOfxDate($this->ofxTag($block, 'DTPOSTED')),
                    'amount' => (float) $this->ofxTag($block, 'TRNAMT'),
                    'fitid' => $this->ofxTag($block, 'FITID'),
                    'memo' => $this->ofxTag($block, 'MEMO') ?: $this->ofxTag($block, 'NAME'),
                ];
            }
        }

        return $transactions;
    }

    private function ofxTag(string $block, string $tag): ?string
    {
        if (preg_match('/<'.$tag.'>([^<\r\n]+)/i', $block, $match)) {
            return trim($match[1]);
        }

        return null;
    }

    private function parseOfxDate(?string $value): ?string
    {
        if ($value === null || strlen($value) < 8) {
            return null;
        }

        return substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);
    }

    /**
     * @param  array<int, array<string, mixed>>  $transactions
     * @return array<int, array<string, mixed>>
     */
    private function matchTransactions(array $transactions): array
    {
        $matches = [];

        foreach ($transactions as $transaction) {
            $amount = abs((float) ($transaction['amount'] ?? 0));

            $title = FinancialTitle::query()
                ->whereRaw('ABS(amount - ?) < 0.01', [$amount])
                ->when(
                    ! empty($transaction['memo']),
                    fn ($query) => $query->where('description', 'like', '%'.$transaction['memo'].'%')
                )
                ->first();

            if (! $title && $amount > 0) {
                $title = FinancialTitle::query()
                    ->whereRaw('ABS(amount - ?) < 0.01', [$amount])
                    ->first();
            }

            $matches[] = [
                'transaction' => $transaction,
                'title' => $title ? [
                    'id' => $title->id,
                    'description' => $title->description,
                    'amount' => (float) $title->amount,
                    'due_date' => $title->due_date?->toDateString(),
                ] : null,
                'matched' => $title !== null,
            ];
        }

        return $matches;
    }
}
