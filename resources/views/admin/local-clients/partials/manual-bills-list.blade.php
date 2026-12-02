<p class="lc-help-text !mb-5">
    These bills use domains from the inventory. The report link opens the campaign lines. Delete removes only this local bill.
</p>
<div class="overflow-x-auto w-full max-w-full min-w-0">
    <table class="w-full min-w-[760px] border border-gray-200 border-collapse text-sm">
        <thead>
            <tr class="bg-[var(--sidebar-bg)] text-white">
                @foreach (['Campaign', 'Type', 'Total', 'Status', 'Report', 'Actions'] as $heading)
                    <th class="border border-gray-200 font-sans !font-normal !px-3 !py-3 text-left">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($manualBills as $bill)
                <tr class="hover:bg-gray-50 border-b border-gray-100">
                    <td class="border border-gray-200 !px-3 !py-2.5 text-gray-900">{{ $bill->campaign_no }}</td>
                    <td class="border border-gray-200 !px-3 !py-2.5 text-gray-700">{{ $bill->kindLabel() }}</td>
                    <td class="border border-gray-200 !px-3 !py-2.5 font-semibold text-gray-900 tabular-nums">
                        {{ \App\Support\CurrencyFormatter::format($bill->billing_total, $bill->billing_currency) }}
                    </td>
                    <td class="border border-gray-200 !px-3 !py-2.5">
                        <span class="lc-status-badge {{ $bill->billing_payment_status === 'paid' ? 'paid' : 'unpaid' }}">
                            {{ \App\Services\LocalClientBillingService::paymentStatusLabel($bill->billing_payment_status) }}
                        </span>
                    </td>
                    <td class="border border-gray-200 !px-3 !py-2.5">
                        @if (filled($bill->report_token))
                            <a href="{{ route('admin.local-client.manual-billing.report', [$bill->id, $bill->report_token]) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="lc-table-btn lc-table-btn-view">
                                <span class="material-symbols-outlined">visibility</span>
                                View report
                            </a>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="border border-gray-200 !px-3 !py-2.5">
                        @include('admin.local-clients.partials.entered-bill-delete-form', ['localClient' => $localClient, 'bill' => $bill])
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
