@extends('layouts.app')

@section('title', 'EXPIM: О системе')

@section('content')
    <header class="page-head">
        <h1>{{ $content['title'] }}</h1>
        <div class="page-head__actions">
            <a class="btn btn--secondary" href="{{ route('system.docx') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5M5 20h14"/></svg>
                Скачать docx
            </a>
        </div>
    </header>

    <article class="doc">
        <p class="doc__lead">{{ $content['lead'] }}</p>

        @foreach ($content['sections'] as $section)
            <section class="doc__section" id="{{ $section['id'] }}">
                @if (! empty($section['part']))
                    <p class="doc__part">{{ $section['part'] }}</p>
                @endif
                <h2>{{ $section['title'] }}</h2>

                @foreach ($section['blocks'] as $block)
                    @if ($block['type'] === 'p')
                        <p>{{ $block['text'] }}</p>
                    @elseif ($block['type'] === 'list')
                        <ul>
                            @foreach ($block['items'] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    @elseif ($block['type'] === 'image')
                        <figure>
                            <img src="{{ asset('diagrams/'.$block['src']) }}" alt="{{ $block['alt'] }}">
                            <figcaption>{{ $block['caption'] }}</figcaption>
                        </figure>
                    @endif
                @endforeach
            </section>
        @endforeach
    </article>
@endsection
