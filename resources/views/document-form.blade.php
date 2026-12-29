<form method="post" enctype="multipart/form-data" action="{{ route('documents.store') }}" class="row g-3 mt-1">
    @csrf
    <input type="hidden" name="kind" value="{{ $kind }}">
    @if($previous)
        <input type="hidden" name="previous" value="{{ $previous->id }}">
        <p class="small mb-0">Replace the complete contents. This ends the previous share and keeps its history.</p>
    @elseif($invoice)
        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
        <input type="hidden" name="customer_id" value="{{ $invoice->customer_id }}">
    @else
        <label class="col-12">Customer
            <select required name="customer_id" class="form-select">
                <option value="">Choose a customer</option>
                @foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->email }}</option>@endforeach
            </select>
        </label>
    @endif
    <label class="col-md-7">Title<input required name="title" maxlength="120" class="form-control" value="{{ $previous?->title }}"></label>
    <label class="col-md-5">Renewal date (optional)<input type="date" name="renew_on" class="form-control" value="{{ $previous?->renew_on }}"></label>
    @if($kind==='agreement')
        <label>Agreement terms<textarea required class="form-control" name="terms" rows="7" maxlength="12000" placeholder="Describe the scope, price, payment terms, duration and renewal conditions."></textarea></label>
    @else
        <label>PDF, PNG or JPEG · up to 2 MB<input class="form-control" type="file" required name="attachment" accept=".pdf,.png,.jpg,.jpeg"></label>
    @endif
    <div><button class="btn btn-primary">Save private version</button></div>
</form>
