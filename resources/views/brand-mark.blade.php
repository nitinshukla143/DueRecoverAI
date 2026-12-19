@if($workspace->brand?->logo)
    <img src="{{ $workspace->brand->logo }}" alt="" style="max-width:clamp(42px,14vw,136px);max-height:58px;object-fit:contain">
@else
    <span class="rounded-3 p-3" style="background:{{ $workspace->brand_color }}"></span>
@endif
