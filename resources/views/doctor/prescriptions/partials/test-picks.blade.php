{{-- Tick boxes from the doctor's test list that add or remove a test name in the investigations field. They have no
     name, so only the field is sent. The search box filters them and can add a new test to the list. --}}
@php
    $groups = [
        'often' => ['You often order', $suggestions['often']],
        'others' => [$suggestions['often'] === [] ? 'Your tests' : 'Your other tests', $suggestions['others']],
    ];
@endphp
<div class="rx-test-picks" data-rx-test-picks data-rx-test-target="investigations" data-rx-test-add-url="{{ $workspace->url('doctor.tests.store') }}">
    <div class="rx-test-picks__tools">
        <label class="visually-hidden" for="rx-test-search">Find or add a test</label>
        <input class="form-control form-control-sm" id="rx-test-search" type="search" maxlength="{{ App\Models\DoctorTest::NAME_MAX_LENGTH }}" placeholder="Find or add a test" autocomplete="off" data-rx-test-search>
        <button class="btn btn-sm btn-outline-primary text-nowrap" type="button" data-rx-test-add hidden><i class="fa-solid fa-plus me-1" aria-hidden="true"></i><span data-rx-test-add-label>Add</span></button>
        <a class="small text-nowrap" href="{{ $workspace->url('doctor.tests.index') }}">My tests</a>
    </div>
    <p class="rx-test-picks__error text-danger small mb-1" data-rx-test-error role="alert" hidden></p>
    <p class="rx-test-picks__hint">Tick to add a test, untick to remove it. You can still type any test in the box above.</p>
    @foreach ($groups as $key => [$heading, $tests])
        <fieldset class="rx-test-picks__group" data-rx-test-group="{{ $key }}" @if ($tests === [] && $key === 'often') hidden @endif>
            <legend class="rx-test-picks__heading">{{ $heading }}</legend>
            <div class="rx-test-picks__list" data-rx-test-list>
                @foreach ($tests as $test)
                    <label class="rx-test-pick">
                        <input class="form-check-input" type="checkbox" value="{{ $test }}" data-rx-test-pick>
                        <span>{{ $test }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    <p class="rx-test-picks__hint mb-0" data-rx-test-empty @if ($suggestions['often'] !== [] || $suggestions['others'] !== []) hidden @endif>No tests on your list yet. Type a test above and press Add, or add the common tests on My tests.</p>
</div>
