{{-- Tick boxes that add or remove a line in a free-text field ($target): the doctor's own frequent lines, then common
     ones for their specialty (CommonPhrases). They have no name, so only the field is sent. --}}
@php
    $isComplaints = $target === App\Services\CommonPhrases::KIND_COMPLAINTS;
    $groups = array_filter([
        'often' => [$isComplaints ? 'You often write' : 'Your usual advice', $suggestions['often']],
        'common' => [$suggestions['often'] === [] ? 'Common' : 'More common', $suggestions['common']],
    ], fn (array $group): bool => $group[1] !== []);
@endphp
@if ($groups !== [])
    <div class="rx-test-picks rx-phrase-picks" data-rx-phrase-picks data-rx-phrase-target="{{ $target }}" @if ($isComplaints) data-rx-phrase-commas @endif>
        <p class="rx-test-picks__hint">{{ $isComplaints ? 'Tick to add a complaint, then type how long, like "for 3 days".' : 'Tick to add a line, untick to remove it.' }} Lines you write often show up here.</p>
        @foreach ($groups as $key => [$heading, $lines])
            <fieldset class="rx-test-picks__group">
                <legend class="rx-test-picks__heading">{{ $heading }}</legend>
                <div class="rx-test-picks__list">
                    @foreach ($lines as $line)
                        <label class="rx-test-pick">
                            <input class="form-check-input" type="checkbox" value="{{ $line }}" data-rx-phrase-pick>
                            <span>{{ $line }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>
@endif
