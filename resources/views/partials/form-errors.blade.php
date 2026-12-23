@if ($errors->any())
    <ul class="form-errors" role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
@if (session('error'))
    <div class="form-errors" role="alert">{{ session('error') }}</div>
@endif
