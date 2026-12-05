@extends('layouts.app')

@section('title', 'Tests | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prescriptions</p>
                <h1 class="doctor-page-title">{{ $workspace->inAssistantWorkspace() ? 'Tests of '.$workspace->currentDoctorProfile()->user->name : 'My tests' }}</h1>
                <p class="text-secondary mb-0">The tests offered as tick boxes under Investigations in the prescription writer. The ones ordered most often are shown first.</p>
            </div>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">{{ $errors->first() }}</x-ui.alert>
        @endif

        <section class="doctor-panel mb-4" aria-labelledby="add-test-heading">
            <h2 class="doctor-panel__title mb-3" id="add-test-heading">Add a test</h2>
            <form class="d-flex flex-wrap gap-2" method="POST" action="{{ $workspace->url('doctor.tests.store') }}" data-disable-on-submit>
                @csrf
                <label class="visually-hidden" for="test-name">Test name</label>
                <input class="form-control test-add__input @error('name') is-invalid @enderror" id="test-name" name="name" maxlength="{{ App\Models\DoctorTest::NAME_MAX_LENGTH }}" placeholder="For example: S. ferritin" value="{{ old('name') }}" required>
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Add test</button>
            </form>
        </section>

        <section class="medicine-common" aria-labelledby="common-tests-heading">
            <div>
                <h2 class="h6 mb-1" id="common-tests-heading"><i class="fa-solid fa-layer-group me-1 text-primary" aria-hidden="true"></i>Common tests{{ $specialty !== '' ? ' for '.$specialty : '' }}</h2>
                <p class="small text-secondary mb-0">
                    {{ $commonCount }} common {{ Str::plural('test', $commonCount) }} on this list{{ $commonMissing > 0 ? ', '.$commonMissing.' more available' : '' }}.
                    They depend on the specialties on {{ $workspace->inAssistantWorkspace() ? 'the doctor\'s' : 'your' }} profile and are a starting point: check them against {{ $workspace->inAssistantWorkspace() ? 'the doctor\'s' : 'your' }} practice. Tests you add are never removed with them.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($commonMissing > 0)
                    <form method="POST" action="{{ $workspace->url('doctor.tests.common.restore') }}" data-disable-on-submit>
                        @csrf
                        <button class="btn btn-sm btn-outline-primary" type="submit">Add the {{ $commonCount === 0 ? '' : 'missing ' }}common tests</button>
                    </form>
                @endif
                @if ($commonCount > 0)
                    <form method="POST" action="{{ $workspace->url('doctor.tests.common.remove') }}" data-confirm="Remove all {{ $commonCount }} common tests from the list? Tests you added stay. You can add the common ones back later.">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger" type="submit">Remove all common tests</button>
                    </form>
                @endif
            </div>
        </section>

        @if ($tests->isEmpty())
            <x-ui.empty-state icon="fa-solid fa-flask-vial" title="No tests yet" message="Add tests above, or add the common tests. They appear as tick boxes in the prescription writer." />
        @else
            <section class="doctor-panel" aria-label="Tests on the list">
                <p class="small text-secondary mb-3">{{ $tests->count() }} {{ Str::plural('test', $tests->count()) }}</p>
                <ul class="test-list">
                    @foreach ($tests as $test)
                        <li class="test-list__item">
                            <span>{{ $test->name }}@if ($test->is_common)<span class="visually-hidden"> (common)</span>@endif</span>
                            <form method="POST" action="{{ $workspace->url('doctor.tests.destroy', $test) }}" data-confirm="Remove &quot;{{ $test->name }}&quot; from the list? Prescriptions already written keep it.">
                                @csrf @method('DELETE')
                                <button class="test-list__remove" type="submit" aria-label="Remove {{ $test->name }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div></div>
@endsection
