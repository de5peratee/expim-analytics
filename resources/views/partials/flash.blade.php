@if ($periodError)
    <div class="alert alert--error" role="alert">{{ $periodError }} Показан весь период.</div>
@endif
@if (session('status'))
    <div class="alert alert--ok" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert--error" role="alert">{{ session('error') }}</div>
@endif
