@extends('layouts.app')

@section('title', 'Prescription templates | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prescriptions</p>
                <h1 class="doctor-page-title">Prescription templates</h1>
                <p class="text-secondary mb-0">Your saved medicine sets. Save one from any prescription, then apply it while writing a new one.</p>
            </div>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif

        @if ($templates->isEmpty())
            <x-ui.empty-state icon="fa-regular fa-file-lines" title="Save your first template" message='Open a prescription you wrote and choose "Save as template" to reuse its medicines, tests and advice.' />
        @else
            <div class="row g-3">
                @foreach ($templates as $template)
                    <div class="col-md-6 col-xl-4">
                        <section class="doctor-panel h-100" aria-labelledby="template-{{ $template->id }}">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <h2 class="doctor-panel__title" id="template-{{ $template->id }}">{{ $template->name }}</h2>
                                <form method="POST" action="{{ route('doctor.prescription-templates.destroy', $template) }}" data-confirm="Delete the template &quot;{{ $template->name }}&quot;? Prescriptions already written are not changed.">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger" type="submit">Delete</button>
                                </form>
                            </div>
                            @if (filled($template->content['diagnosis'] ?? null))
                                <p class="small text-secondary mb-2">Dx: {{ $template->content['diagnosis'] }}</p>
                            @endif
                            <ol class="small mb-0 ps-3">
                                @foreach ($template->content['items'] ?? [] as $item)
                                    <li>{{ $item['medicine'] }}@if (filled($item['dose'] ?? null)) <span class="text-secondary">· {{ $item['dose'] }}</span>@endif</li>
                                @endforeach
                            </ol>
                        </section>
                    </div>
                @endforeach
            </div>
        @endif
    </div></div>
@endsection
