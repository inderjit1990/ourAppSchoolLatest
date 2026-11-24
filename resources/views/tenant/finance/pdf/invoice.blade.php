<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fee Invoice — {{ $ledger->invoice_number }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 13px;
            color: #1f2937;
            margin: 0;
            padding: 30px;
        }
        .header {
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }
        .header table { width: 100%; }
        .school-name { font-size: 20px; font-weight: bold; color: #111827; margin: 0; }
        .invoice-title { font-size: 20px; font-weight: 800; color: #1e40af; text-align: right; }
        .table { width: 100%; border-collapse: collapse; margin-top: 16px; margin-bottom: 20px; }
        .table th { background-color: #f3f4f6; border-bottom: 1px solid #d1d5db; padding: 10px; text-align: left; font-size: 11px; text-transform: uppercase; }
        .table td { border-bottom: 1px solid #e5e7eb; padding: 10px; }
        .summary-table { width: 320px; margin-left: auto; border-collapse: collapse; }
        .summary-table td { padding: 6px 10px; }
        .summary-table .total-row { border-top: 2px solid #111827; font-size: 15px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%;">
            <tr>
                <td>
                    <h1 class="school-name">{{ $tenant->school_name }}</h1>
                    <div style="font-size: 11px; color: #6b7280; margin-top: 4px;">
                        {{ $tenant->country() }} &bull; {{ $tenant->domain }}<br>
                        @if($tenant->financeSettings?->tax_registration_number)
                            <span>{{ $tenant->financeSettings->tax_label }}: {{ $tenant->financeSettings->tax_registration_number }}</span>
                        @endif
                    </div>
                </td>
                <td style="text-align: right;">
                    <div class="invoice-title">FEE INVOICE</div>
                    <div style="font-family: monospace; font-size: 13px; font-weight: bold;">{{ $ledger->invoice_number }}</div>
                    <div style="font-size: 11px; color: #6b7280;">Due Date: <strong>{{ $ledger->due_date->format('d M Y') }}</strong></div>
                </td>
            </tr>
        </table>
    </div>

    <table style="width: 100%; margin-bottom: 20px; font-size: 12px;">
        <tr>
            <td style="width: 50%;">
                <strong>Billed To:</strong><br>
                {{ $student->full_name }}<br>
                Admission #: <strong>{{ $student->admission_number }}</strong><br>
                Class: {{ $student->currentEnrollment?->schoolClass?->name ?? '—' }} - {{ $student->currentEnrollment?->section?->name ?? '—' }}
            </td>
            <td style="width: 50%; text-align: right;">
                <strong>Invoice Status:</strong> <span style="text-transform: uppercase; font-weight: bold; color: {{ $ledger->status === 'paid' ? 'green' : 'red' }};">{{ $ledger->status }}</span><br>
                Billing Cycle: {{ ucfirst($ledger->feeStructure?->billing_cycle ?? 'One-time') }}<br>
                Generated Date: {{ $ledger->created_at->format('d M Y') }}
            </td>
        </tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th>Description</th>
                <th style="text-align: right;">Base Amount</th>
                <th style="text-align: right;">Discount</th>
                <th style="text-align: right;">Tax</th>
                <th style="text-align: right;">Net Payable</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>{{ $ledger->feeHead?->name }}</strong>
                    <div style="font-size: 11px; color: #6b7280;">{{ $ledger->feeStructure?->name }}</div>
                </td>
                <td style="text-align: right; font-family: monospace;">{{ \App\Support\MoneyFormatter::format($ledger->base_amount, $tenant) }}</td>
                <td style="text-align: right; font-family: monospace; color: green;">
                    {{ $ledger->discount_amount > 0 ? '-' . \App\Support\MoneyFormatter::format($ledger->discount_amount, $tenant) : '—' }}
                </td>
                <td style="text-align: right; font-family: monospace;">
                    {{ $ledger->tax_amount > 0 ? '+' . \App\Support\MoneyFormatter::format($ledger->tax_amount, $tenant) : '—' }}
                </td>
                <td style="text-align: right; font-family: monospace; font-weight: bold;">
                    {{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}
                </td>
            </tr>
        </tbody>
    </table>

    <table class="summary-table">
        <tr>
            <td>Net Payable:</td>
            <td style="text-align: right; font-family: monospace; font-weight: bold;">{{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}</td>
        </tr>
        <tr>
            <td>Amount Paid:</td>
            <td style="text-align: right; font-family: monospace; color: #1e40af;">{{ \App\Support\MoneyFormatter::format($ledger->paid_amount, $tenant) }}</td>
        </tr>
        <tr class="total-row">
            <td>Remaining Balance Due:</td>
            <td style="text-align: right; font-family: monospace; color: {{ $ledger->remainingDue() > 0 ? '#b91c1c' : '#15803d' }};">
                {{ \App\Support\MoneyFormatter::format($ledger->remainingDue(), $tenant) }}
            </td>
        </tr>
    </table>

    <div style="margin-top: 40px; border-top: 1px solid #e5e7eb; padding-top: 16px; font-size: 11px; color: #6b7280;">
        Please make payments before the due date to avoid automated late fine penalties. Checks should be made payable to "{{ $tenant->school_name }}".
    </div>
</body>
</html>
