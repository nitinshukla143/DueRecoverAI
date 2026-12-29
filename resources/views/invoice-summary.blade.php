@isset($printWorkspace)
    <style>body{font:10pt "DejaVu Sans",sans-serif;color:#192542} th,td{padding:8px;border-bottom:1px solid #dee2ee}th{background:#eef0ff} table{width:100%;border-collapse:collapse}</style>
    <h1>{{ $printWorkspace }} · {{ $today }}</h1>
@endisset
<section class="panel p-4 mb-4">
    @unless(isset($printWorkspace))<a class="float-end" href="{{ route('invoice-automation.report') }}">Report PDF ↓</a>@endunless
    <h2 class="h4">Collection performance</h2>
    <p class="small">All invoices · Collection rate is confirmed receipts divided by billed value. Credits are shown separately.</p>
    <div class="table-responsive"><table class="table align-middle text-nowrap">
        <thead><tr><th>Currency</th><th>Invoices</th><th>Billed</th><th>Received</th><th>Rate</th><th>Credits</th><th>Open</th><th>Overdue</th></tr></thead>
        <tbody>
        @forelse($performance as $row)
            <tr><th>{{ $row->currency }}</th><td>{{ $row->issued }}</td>
                @foreach(['billed','collected','credits','outstanding','overdue'] as $field)
                    <td>{{ App\Services\Regional::money($row->$field,$row->currency) }}</td>
                    @if($field==='collected')<td class="fw-bold">{{ $row->billed?round(100*$row->collected/$row->billed,1).'%' : '—' }}</td>@endif
                @endforeach
            </tr>
        @empty<tr><td colspan="8">No invoices yet.</td></tr>@endforelse
        </tbody>
    </table></div>
</section>
