@isset($errors['comparison'])
    <p role="alert" class="error"><bdi>{{ $errors['comparison']->pointer }}</bdi> {{ $errors['comparison']->getMessage() }}</p>
@endisset
@if ($report)
    <section class="report" aria-labelledby="verdict">
        <div class="heading">
            <h2 tabindex="-1" id="verdict" class="{{ $report->verdict() }}">{{ __('inspector.'.$report->verdict()) }}</h2>
            <button class="secondary" type="button" data-download="report.json">{{ __('inspector.export') }}</button>
            <template id="report.json">{{ $report->json() }}</template>
        </div>
        <div class="counts">
            @foreach ($report->jsonSerialize()['counts'] as $severity => $count)
                <span class="{{ $severity }}"><strong>{{ $count }}</strong> {{ __('inspector.'.$severity) }}</span>
            @endforeach
        </div>
        @if ($findings)
            <div class="filters">
                <label>{{ __('inspector.endpoint') }}
                    <select id="endpoint">
                        <option value="">{{ __('inspector.all') }}</option>
                        @foreach (array_unique(array_column($findings, 'operation')) as $operation)
                            @if ($operation !== '')<option dir="ltr">{{ $operation }}</option>@endif
                        @endforeach
                    </select>
                </label>
                <label>{{ __('inspector.severity') }}
                    <select id="severity">
                        <option value="">{{ __('inspector.all') }}</option>
                        @foreach (array_unique(array_column($findings, 'severity')) as $severity)
                            <option value="{{ $severity }}">{{ __('inspector.'.$severity) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p id="empty" hidden>{{ __('inspector.empty') }}</p>
        @else
            <p>{{ __('inspector.clear') }}</p>
        @endif
        @foreach ($findings as $index => $finding)
            <article data-endpoint="{{ $finding['operation'] }}" data-severity="{{ $finding['severity'] }}">
                <div class="finding-head">
                    <span class="badge {{ $finding['severity'] }}">{{ __('inspector.'.$finding['severity']) }}</span>
                    <h3 dir="ltr">{{ $finding['operation'] ?: 'OpenAPI' }}</h3>
                    <code dir="ltr">{{ $finding['rule'] }}</code>
                </div>
                <p>{{ $tests[$index] ? __('inspector.narrowed') : $finding['impact'] }}</p>
                <div class="evidence">
                    @foreach (['baseline', 'candidate'] as $side)
                        <div>
                            <strong>{{ __('inspector.'.$side) }}</strong>
                            <code dir="ltr">{{ $finding[$side]['pointer'] ?? '—' }}</code>
                            <pre dir="ltr">{{ json_encode($finding[$side]['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                        </div>
                    @endforeach
                </div>
                @if ($finding['example'])
                    <h4>{{ __('inspector.example') }}</h4>
                    <pre dir="ltr">{{ json_encode($finding['example'], JSON_UNESCAPED_UNICODE) }}</pre>
                @endif
                @if ($tests[$index])
                    <details class="test">
                        <summary>{{ __('inspector.test') }}</summary>
                        <p>{{ __('inspector.warning') }}</p>
                        <pre dir="ltr">php verify-priority.php https://test.example</pre>
                        <button type="button" class="secondary" data-download="verify-priority.php">{{ __('inspector.download') }}</button>
                        <pre dir="ltr" id="verify-priority.php">{{ $tests[$index] }}</pre>
                    </details>
                @else
                    <p class="note">{{ __('inspector.unavailable') }}</p>
                @endif
            </article>
        @endforeach
    </section>
@endif
