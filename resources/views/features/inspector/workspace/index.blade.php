<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API Contract Inspector</title>
    <link rel="icon" href="{{ Vite::asset('assets/logo.png') }}">
    @vite('resources/inspector/workspace.ts')
</head>
<body>
<header>
    <div class="bar">
        <a href="{{ route('inspector') }}" class="brand">
            <img src="{{ Vite::asset('assets/logo.png') }}" alt="" width="38" height="38">
            <span>API Contract Inspector</span>
        </a>
        <nav aria-label="{{ __('inspector.preferences') }}">
            <button id="theme" type="button" class="icon" aria-label="{{ __('inspector.dark') }}"
                data-dark="{{ __('inspector.dark') }}" data-light="{{ __('inspector.light') }}">☾</button>
            <details id="language">
                <summary>{{ ['en' => 'English', 'th' => 'ไทย', 'ar' => 'العربية'][app()->getLocale()] }} <span aria-hidden="true">⌄</span></summary>
                <div class="menu">
                    @foreach (['en' => 'English', 'th' => 'ไทย', 'ar' => 'العربية'] as $lang => $label)
                        <a href="{{ route('inspector', ['lang' => $lang]) }}" lang="{{ $lang }}" data-lang="{{ $lang }}">{{ $label }}</a>
                    @endforeach
                </div>
            </details>
        </nav>
    </div>
</header>
<main>
    <div class="heading">
        <div>
            <h1>{{ __('inspector.title') }}</h1>
            <p>{{ __('inspector.intro') }}</p>
        </div>
        <button id="sample" type="button" class="secondary">{{ __('inspector.sample') }}</button>
    </div>
    <form action="{{ route('compare', ['lang' => app()->getLocale()]) }}" method="post" id="compare">
        @csrf
        <div class="editors">
            @foreach ($inputs as $side => $value)
                <section class="editor">
                    <div class="editor-head">
                        <label for="{{ $side }}"><span class="dot {{ $side }}"></span>{{ __('inspector.'.$side) }}</label>
                        <label class="upload" for="{{ $side }}-file">{{ __('inspector.upload') }}</label>
                        <input type="file" class="visually-hidden" id="{{ $side }}-file" data-input="{{ $side }}" accept=".json,.yaml,.yml">
                    </div>
                    <textarea dir="ltr" id="{{ $side }}" name="{{ $side }}" spellcheck="false" autocomplete="off"
                        aria-describedby="{{ $side }}-error" placeholder="{{ __('inspector.paste') }}" required>{{ $value }}</textarea>
                    <template id="{{ $side }}-sample">{{ $examples[$side] }}</template>
                    <p role="alert" class="error" id="{{ $side }}-error">
                        @isset($errors[$side])<bdi>{{ $errors[$side]->pointer }}</bdi> {{ $errors[$side]->getMessage() }}@endisset
                    </p>
                </section>
            @endforeach
        </div>
        <div class="actions">
            <span>{{ __('inspector.limit') }}</span>
            <button class="primary" type="submit">{{ __('inspector.compare') }} <span aria-hidden="true">→</span></button>
        </div>
        <p id="notice" class="error" role="alert" data-error="{{ __('inspector.error') }}" data-large="{{ __('inspector.large') }}"></p>
    </form>
    <div id="results" aria-live="polite">
        @include('features.inspector.workspace.workspaceResults')
    </div>
</main>
</body>
</html>
