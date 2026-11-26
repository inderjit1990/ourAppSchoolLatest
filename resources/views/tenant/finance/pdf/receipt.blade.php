<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fee Receipt — {{ $payment->receipt_number }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #1f2937;
            margin: 0;
            padding: 24px;
        }
        .header {
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .header table { width: 100%; }
        .school-name {
            font-size: 18px;
            font-bold: bold;
            color: #111827;
            margin: 0;
        }
        .receipt-title {
            font-size: 16px;
            font-weight: 800;
            color: #1e40af;
            text-align: right;
        }
        .info-grid {
            width: 100%;
            margin-bottom: 16px;
            font-size: 11px;
        }
        .info-grid td { padding: 3px 0; }
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .table th {
            background-color: #f3f4f6;
            border-bottom: 1px solid #d1d5db;
            padding: 8px;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
        }
        .table td {
            border-bottom: 1px solid #e5e7eb;
            padding: 8px;
            font-size: 11px;
        }
        .total-box {
            text-align: right;
            font-size: 13px;
            font-weight: bold;
        }
        .footer {
            margin-top: 30px;
            border-top: 1px dashed #d1d5db;
            padding-top: 12px;
            font-size: 10px;
            color: #6b7280;
        }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <h1 class="school-name">{{ $tenant->school_name }}</h1>
                    <div style="font-size: 11px; color: #4b5563;">
                        {{ $tenant->country() }} &bull; {{ $tenant->domain }}
                        @if($tenant->financeSettings?->tax_registration_number)
                            <br><span>{{ $tenant->financeSettings->tax_label }}: {{ $tenant->financeSettings->tax_registration_number }}</span>
                        @endif
                    </div>
                </td>
                <td style="text-align: right;">
                    <div class="receipt-title">FEE RECEIPT</div>
                    <div style="font-family: monospace; font-size: 12px; font-weight: bold; color: #111827;">
                        {{ $payment->receipt_number }}
                    </div>
                    <div style="font-size: 11px; color: #6b7280;">Date: {{ $payment->paid_at->format('d M Y, h:i A') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-grid">
        <tr>
            <td style="width: 50%;">
                <strong>Student:</strong> {{ $student->full_name }}<br>
                <strong>Admission #:</strong> {{ $student->admission_number }}<br>
                <strong>Class &amp; Section:</strong> {{ $student->currentEnrollment?->schoolClass?->name ?? '—' }} - {{ $student->currentEnrollment?->section?->name ?? '—' }}
            </td>
            <td style="width: 50%; text-align: right;">
                <strong>Payment Mode:</strong> {{ ucfirst(str_replace('_', ' ', $payment->payment_mode)) }}<br>
                @if($payment->cheque_number)
                    <strong>Cheque #:</strong> {{ $payment->cheque_number }}<br>
                @endif
                <strong>Collected By:</strong> {{ $payment->collector?->name ?? 'Accounts Desk' }}<br>
                <strong>Status:</strong> {{ ucfirst($payment->status) }}
            </td>
        </tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th>#</th>
                <th>Fee Head / Invoice Item</th>
                <th>Invoice #</th>
                <th style="text-align: right;">Allocated Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($payment->allocations as $idx => $alloc)
            <tr>
                <td style="width: 30px;">{{ $idx + 1 }}</td>
                <td>
                    <strong>{{ $alloc->ledger?->feeHead?->name }}</strong>
                    @if($alloc->ledger?->feeHead?->type === 'fine' || $alloc->ledger?->parent_ledger_id)
                        <span style="font-size: 9px; background: #fee2e2; color: #991b1b; padding: 1px 4px; border-radius: 3px; font-weight: bold; margin-left: 4px;">FINE</span>
                    @elseif($alloc->ledger?->feeStructure)
                        <span style="font-size: 10px; color: #6b7280; display: block;">{{ $alloc->ledger->feeStructure->name }}</span>
                    @endif
                </td>
                <td style="font-family: monospace;">{{ $alloc->ledger?->invoice_number }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: bold;">
                    {{ \App\Support\MoneyFormatter::format($alloc->allocated_amount, $tenant) }}
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="total-box">
        Total Paid: <span style="color: #1e40af; font-family: monospace;">{{ \App\Support\MoneyFormatter::format($payment->total_amount, $tenant) }}</span>
    </div>

    @if($payment->notes)
        <div style="margin-top: 10px; font-size: 11px; color: #4b5563;">
            <strong>Remarks:</strong> {{ $payment->notes }}
        </div>
    @endif

    <div class="footer">
        <table style="width: 100%;">
            <tr>
                <td>This is a computer-generated fee receipt. No physical signature required.</td>
                <td style="text-align: right;">Authorized School Stamp &amp; Signature</td>
            </tr>
        </table>
    </div>
</body>
</html>
