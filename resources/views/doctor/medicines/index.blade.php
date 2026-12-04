@extends('layouts.app')

@section('title', 'Medicines | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prescriptions</p>
                <h1 class="doctor-page-title">{{ $workspace->inAssistantWorkspace() ? 'Medicines of '.$workspace->currentDoctorProfile()->user->name : 'My medicines' }}</h1>
                <p class="text-secondary mb-0">The medicines offered in the prescription writer's dropdown. A usual dose, timing and duration fill in automatically when the medicine is picked.</p>
            </div>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">{{ $errors->first() }}</x-ui.alert>
        @endif

        <section class="doctor-panel mb-4" aria-labelledby="add-medicine-heading">
            <h2 class="doctor-panel__title mb-3" id="add-medicine-heading">Add a medicine</h2>
            <form method="POST" action="{{ $workspace->url('doctor.medicines.store') }}" data-disable-on-submit data-medicine-form>
                @csrf
                @include('doctor.medicines.partials.fields', ['prefix' => 'new'])
            </form>
        </section>

        <section class="medicine-common" aria-labelledby="common-medicines-heading">
            <div>
                <h2 class="h6 mb-1" id="common-medicines-heading"><i class="fa-solid fa-layer-group me-1 text-primary" aria-hidden="true"></i>Common medicines</h2>
                <p class="small text-secondary mb-0">
                    {{ $commonCount }} of {{ $commonAvailable }} common medicines are on this list. They are a starting point: check them against your practice.
                    Medicines you add or edit are never removed with them.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($commonCount < $commonAvailable)
                    <form method="POST" action="{{ $workspace->url('doctor.medicines.common.restore') }}" data-disable-on-submit>
                        @csrf
                        <button class="btn btn-sm btn-outline-primary" type="submit">{{ $commonCount === 0 ? 'Add the common medicines' : 'Add the missing common medicines' }}</button>
                    </form>
                @endif
                @if ($commonCount > 0)
                    <form method="POST" action="{{ $workspace->url('doctor.medicines.common.remove') }}" data-confirm="Remove all {{ $commonCount }} common medicines from the list? Medicines you added or edited stay. You can add the common ones back later.">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger" type="submit">Remove all common medicines</button>
                    </form>
                @endif
            </div>
        </section>

        <form class="d-flex gap-2 mb-3" method="GET" action="{{ $workspace->url('doctor.medicines.index') }}" role="search">
            <label class="visually-hidden" for="search">Search medicines</label>
            <input class="form-control" id="search" name="search" type="search" maxlength="100" placeholder="Search {{ $total }} {{ Str::plural('medicine', $total) }} by name, generic or company" value="{{ $search }}">
            <button class="btn btn-outline-primary" type="submit">Search</button>
        </form>

        @if ($medicines->isEmpty())
            <x-ui.empty-state icon="fa-solid fa-pills" :title="$search ? 'No medicines match' : 'Add your first medicine'" :message="$search ? 'Try another name, or add it above.' : 'Medicines you add here appear in the prescription writer. You can also add the common medicines, or add one while writing a prescription.'" />
        @else
            <section class="doctor-panel">
                <ul class="medicine-list">
                    @foreach ($medicines as $medicine)
                        <li>
                            <div class="medicine-list__row">
                                <div>
                                    <strong>{{ $medicine->label }}</strong>
                                    @if ($medicine->is_common)<span class="badge text-bg-light ms-1">Common</span>@endif
                                    @if ($medicine->detailsLabel() !== '')<span class="d-block small text-secondary">{{ $medicine->detailsLabel() }}</span>@endif
                                    @if ($medicine->defaultsLabel() !== '')<span class="d-block small text-secondary"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>{{ $medicine->defaultsLabel() }}</span>@endif
                                </div>
                                <div class="d-flex gap-2 align-items-start">
                                    <details class="medicine-list__edit">
                                        <summary class="btn btn-sm btn-outline-primary">Edit</summary>
                                    </details>
                                    <form method="POST" action="{{ $workspace->url('doctor.medicines.destroy', $medicine) }}" data-confirm="Remove &quot;{{ $medicine->label }}&quot; from the list? Prescriptions already written keep it.">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link text-danger" type="submit">Remove</button>
                                    </form>
                                </div>
                            </div>
                            <form class="medicine-list__form" method="POST" action="{{ $workspace->url('doctor.medicines.update', $medicine) }}" data-medicine-edit-form data-medicine-form hidden>
                                @csrf @method('PATCH')
                                @include('doctor.medicines.partials.fields', ['prefix' => 'edit_'.$medicine->id, 'medicine' => $medicine])
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
            <div class="mt-3">{{ $medicines->links() }}</div>
        @endif
    </div></div>
@endsection
