<footer class="site-footer">
    <div class="container">
        <div class="row gy-4">
            <div class="col-lg-6">
                <a class="brand d-inline-flex gap-2 align-items-center" href="{{ route('home') }}">
                    <img src="{{ asset('mark.svg') }}" width="32" height="32" alt=""> {{ config('app.name') }}
                </a>
                <p class="mt-3 text-body-secondary">Invoice follow-up for studios and agencies.</p>
            </div>
            @foreach(['Product'=>['features'=>'Features','demo'=>'Product tour','plans'=>'Pricing'],'Support'=>['help'=>'Help center','contact'=>'Contact','privacy'=>'Privacy','terms'=>'Terms'],'Account'=>auth()->check()?['dashboard'=>'Dashboard','billing'=>'Billing']:['login'=>'Sign in','register'=>'Start free','password.request'=>'Reset password']] as $heading=>$items)
                <div class="col-6 col-sm-4 col-lg-2">
                    <h2 class="h6 fw-bold">{{ $heading }}</h2>
                    @foreach($items as $key=>$text)<a class="footer-link" href="{{ route($key) }}">{{ $text }}</a>@endforeach
                </div>
            @endforeach
        </div>
        <div class="border-top pt-3 mt-4 small text-body-secondary">© {{ now()->year }} {{ config('app.operator') ?: config('app.name') }}</div>
    </div>
</footer>
