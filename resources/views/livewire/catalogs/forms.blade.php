<?php

use App\Models\LeadForm;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /**
     * @return Collection<int, LeadForm>
     */
    public function forms(): Collection
    {
        return LeadForm::where('display_mode', 'inline')
            ->with('source')->withCount('leads')->latest()->get();
    }

    public function create(): void
    {
        $form = LeadForm::create([
            'name' => 'Formulario sin título',
            'token' => LeadForm::generateToken(),
            'fields' => LeadForm::defaultFields(),
            'accent_color' => '#0e7490',
            'display_mode' => 'inline',
            'active' => true,
        ]);

        $this->redirectRoute('forms.edit', $form, navigate: true);
    }

    public function toggle(int $id): void
    {
        $form = LeadForm::findOrFail($id);
        $form->update(['active' => ! $form->active]);
    }

    public function delete(int $id): void
    {
        LeadForm::findOrFail($id)->delete();

        session()->flash('status', 'Formulario eliminado.');
    }
}; ?>

<div class="py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div>
                <p class="eyebrow">Captación</p>
                <h2 class="text-xl font-bold text-slate-900 dark:text-white">Formularios web</h2>
            </div>
            <button wire:click="create" class="btn-primary">
                + Nuevo formulario
            </button>
        </div>

        @if (session('status'))
            <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        <div class="card overflow-hidden">
            @forelse ($this->forms() as $form)
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 px-5 py-4 last:border-0">
                    <div class="min-w-0">
                        <a href="{{ route('forms.edit', $form) }}" wire:navigate class="font-medium text-slate-900 dark:text-slate-100 hover:text-[#0e7490]">
                            {{ $form->name }}
                        </a>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            {{ $form->source?->name ?? 'Sin origen' }} ·
                            {{ $form->leads_count }} {{ Str::plural('lead', $form->leads_count) }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                            <span><span class="font-semibold text-slate-700 dark:text-slate-200">{{ number_format($form->views_count) }}</span> vistas</span>
                            <span><span class="font-semibold text-slate-700 dark:text-slate-200">{{ number_format($form->submissions_count) }}</span> envíos</span>
                            @if ($form->views_count > 0)
                                <span class="inline-flex items-center gap-1">
                                    Conversión
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 font-semibold text-green-700 dark:bg-green-900/40 dark:text-green-300">{{ $form->conversionRate() }}%</span>
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    Rebote
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $form->bounceRate() }}%</span>
                                </span>
                            @else
                                <span class="italic">Aún sin vistas registradas</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <button wire:click="toggle({{ $form->id }})"
                                class="rounded-full px-3 py-1 text-xs font-medium {{ $form->active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-slate-500 dark:text-slate-400' }}">
                            {{ $form->active ? 'Activo' : 'Inactivo' }}
                        </button>
                        <a href="{{ route('forms.edit', $form) }}" wire:navigate class="text-sm text-[#0e7490] hover:underline">Editar</a>
                        <button wire:click="delete({{ $form->id }})"
                                wire:confirm="¿Eliminar este formulario? Los leads ya capturados no se borran."
                                class="text-sm text-red-600 hover:underline">Eliminar</button>
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center text-slate-500 dark:text-slate-400">
                    <p>Aún no tienes formularios.</p>
                    <p class="text-sm mt-1">Crea uno para empezar a captar leads desde tu sitio web.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
