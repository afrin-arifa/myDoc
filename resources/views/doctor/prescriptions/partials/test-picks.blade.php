{{-- Tick boxes that add or remove a test name in the investigations field. They have no name, so only the field is sent. --}}
@php
    $groups = array_filter([
        'You often order' => $suggestions['often'],
        ($suggestions['specialty'] ? 'Common in '.$suggestions['specialty'] : 'Common tests') => $suggestions['common'],
    ]);
@endphp
@if ($groups !== [])
    <div class="rx-test-picks" data-rx-test-picks data-rx-test-target="investigations">
        <p class="rx-test-picks__hint">Tick to add a test, untick to remove it. You can still type any other test above.</p>
        @foreach ($groups as $heading => $tests)
            <fieldset class="rx-test-picks__group">
                <legend class="rx-test-picks__heading">{{ $heading }}</legend>
                <div class="rx-test-picks__list">
                    @foreach ($tests as $test)
                        <label class="rx-test-pick">
                            <input class="form-check-input" type="checkbox" value="{{ $test }}" data-rx-test-pick>
                            <span>{{ $test }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>
@endif
