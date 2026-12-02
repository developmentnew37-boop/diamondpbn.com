<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $client->name }} Billing Report</title>
    <style>
        @page { margin: 24px 20px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: #666; margin-bottom: 14px; font-size: 10px; }
        .advance {
            width: 100%;
            margin: 0 0 12px;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-collapse: collapse;
        }
        .advance td { border: none; padding: 0; vertical-align: middle; }
        .advance-label {
            font-size: 8px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #64748b;
        }
        .advance-amount {
            margin-top: 2px;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
        }
        .advance-sub { margin-top: 2px; font-size: 9px; color: #64748b; }
        .grid { width: 100%; margin-bottom: 14px; border-collapse: collapse; }
        .grid td { padding: 8px; border: 1px solid #ddd; vertical-align: top; }
        table.items {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.items th,
        table.items td {
            border: 1px solid #ddd;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
        }
        table.items th { background: #f3f4f6; font-size: 9px; }
        table.items .col-campaign { width: 14%; }
        table.items .col-type { width: 10%; }
        table.items .col-date { width: 12%; }
        table.items .col-total { width: 14%; }
        table.items .col-due { width: 10%; }
        table.items .col-status { width: 8%; }
        table.items .col-url { width: 32%; }
        .wrap {
            word-wrap: break-word;
            word-break: break-all;
            overflow-wrap: anywhere;
            white-space: normal;
        }
        .url-link {
            color: #111;
            text-decoration: none;
            font-size: 8.5px;
            line-height: 1.35;
        }
    </style>
</head>
<body>
    @php
        $softBreak = static function (?string $value, int $chunk = 28): string {
            $value = (string) ($value ?? '');
            if ($value === '') {
                return '—';
            }

            $zwsp = json_decode('"\u200b"') ?: '';
            $broken = preg_replace('#([/?&=.\-_])#', '$1'.$zwsp, $value) ?? $value;
            $broken = preg_replace('/(.{'.$chunk.'})/u', '$1'.$zwsp, $broken) ?? $broken;

            return e($broken);
        };
    @endphp

    <h1>{{ $client->name }}</h1>
    @if (($clientAdvance['cents'] ?? 0) > 0 || ! empty($clientAdvance['others']))
        <table class="advance">
            <tr>
                <td>
                    <div class="advance-label">Advance</div>
                    @if (($clientAdvance['cents'] ?? 0) > 0)
                        <div class="advance-amount">{{ $clientAdvance['formatted'] }}</div>
                    @endif
                    @foreach ($clientAdvance['others'] ?? [] as $otherAdvance)
                        <div class="advance-amount">{{ $otherAdvance }}</div>
                    @endforeach
                    <div class="advance-sub">Held for this client, not yet on a campaign</div>
                </td>
            </tr>
        </table>
    @endif
    <div class="muted">
        Billing report · {{ $client->default_currency }}
        @if (! empty($filters['is_active']) && ! empty($filters['label']))
            · Filter: {{ $filters['label'] }}
        @endif
    </div>

    @php
        $overallOutstanding = $overallOutstanding ?? [
            'total_unpaid_formatted' => '—',
            'unpaid_count' => 0,
            'has_unpaid' => false,
            'breakdown' => [],
        ];
    @endphp

    <table class="grid">
        <tr>
            <td colspan="3">
                <strong>Overall outstanding (all months)</strong><br>
                @if ($overallOutstanding['has_unpaid'])
                    {{ $overallOutstanding['total_unpaid_formatted'] }} ({{ $overallOutstanding['unpaid_count'] }} campaigns)
                    @if (! empty($overallOutstanding['breakdown']))
                        <div style="margin-top: 6px; font-size: 9px; line-height: 1.5;">
                            @foreach ($overallOutstanding['breakdown'] as $monthRow)
                                {{ $monthRow['formatted_amount'] }} remaining in {{ $monthRow['label'] }}@if (! $loop->last); @endif
                            @endforeach
                        </div>
                    @endif
                @else
                    All clear — no outstanding balance
                @endif
            </td>
        </tr>
    </table>

    <table class="grid">
        <tr>
            @if (($filters['status_selection'] ?? 'unpaid') === 'all')
                <td><strong>Total billed</strong><br>{{ $summary['total_billed'] }}</td>
                <td><strong>Paid</strong><br>{{ $summary['total_paid'] }} ({{ $summary['paid_count'] }})</td>
                <td><strong>Unpaid</strong><br>{{ $summary['total_unpaid'] }} ({{ $summary['unpaid_count'] }})</td>
            @elseif (($filters['status_selection'] ?? 'unpaid') === 'paid')
                <td><strong>Paid</strong><br>{{ $summary['total_paid'] }} ({{ $summary['paid_count'] }} campaigns)</td>
            @else
                <td><strong>This month outstanding</strong><br>{{ $summary['total_unpaid'] }} ({{ $summary['unpaid_count'] }} campaigns)</td>
            @endif
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="col-campaign">Campaign</th>
                <th class="col-type">Type</th>
                <th class="col-date">Date</th>
                <th class="col-total">Total</th>
                <th class="col-due">Due now</th>
                <th class="col-status">Status</th>
                <th class="col-url">Report URL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($campaigns as $row)
                <tr>
                    <td class="col-campaign wrap">
                        {!! $softBreak($row['campaign_no'] ?? '', 22) !!}
                        @if (! empty($row['quantity']))
                            <div style="font-size: 8px; color: #555; margin-top: 2px;">Quantity {{ (int) $row['quantity'] }}</div>
                        @endif
                    </td>
                    <td class="col-type wrap">{{ $row['type_label'] }}</td>
                    <td class="col-date wrap">{{ $row['created_at'] }}</td>
                    <td class="col-total">
                        {{ \App\Support\CurrencyFormatter::format($row['billing_total'], $row['billing_currency'] ?? $client->default_currency) }}
                        @if (! empty($row['billing_has_credit']))
                            <div style="font-size: 8px; color: #555; margin-top: 2px;">
                                Already paid {{ \App\Support\CurrencyFormatter::format($row['billing_amount_paid'], $row['billing_currency'] ?? $client->default_currency) }}
                            </div>
                        @endif
                    </td>
                    <td class="col-due">
                        @if (! empty($row['billing_has_credit']))
                            {{ \App\Support\CurrencyFormatter::format($row['billing_balance_due'], $row['billing_currency'] ?? $client->default_currency) }}
                        @else
                            —
                        @endif
                    </td>
                    <td class="col-status">{{ \App\Services\LocalClientBillingService::paymentStatusLabel($row['billing_payment_status'] ?? null) }}</td>
                    <td class="col-url wrap">
                        @if (! empty($row['campaign_deleted']))
                            Deleted
                        @elseif (! empty($row['report_url']))
                            <a class="url-link" href="{{ $row['report_url'] }}">{!! $softBreak($row['report_url'], 34) !!}</a>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
