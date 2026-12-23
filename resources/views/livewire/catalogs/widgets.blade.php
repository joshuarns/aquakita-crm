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
    public function widgets(): Collection
    {
        return LeadForm::where('display_mode', 'floating')
            ->with('source')->withCount('leads')->latest()->get();
    }

    public function create(): void
    {
        $widget = LeadForm::create([
            'name' => 'Widget sin título',
            'token' => LeadForm::generateToken(),
            'fields' => LeadForm::defaultFields(),
            'accent_color' => '#0e7490',
            'display_mode' => 'floating',
            'launcher_label' => '¿En qué podemos ayudarte?',
            'launcher_position' => 'right',
            'active' => true,
        ]);

        $this->redirectRoute('forms.edit', $widget, navigate: true);
    }

    public function toggle(int $id): void
    {
        $widget = LeadForm::findOrFail($id);
        $widget->update(['active' => ! $widget->active]);
    }

    public function delete(int $id): void
    {
        LeadForm::findOrFail($id)->delete();

        session()->flash('status', 'Widget eliminado.');
    }
}; ?>

<div class="py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div>
                <p class="eyebrow">Captación</p>
                <h2 class="text-xl font-bold text-slate-900 dark:text-white">Widgets flotantes</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Botón flotante que abre un formulario en el sitio y avisa por WhatsApp.</p>
            </div>
            <button wire:click="create" class="btn-primary">
                + Nuevo widget
            </button>
        </div>

        @if (session('status'))
            <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        <div class="card overflow-hidden">
            @forelse ($this->widgets() as $widget)
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 px-5 py-4 last:border-0">
                    <div class="min-w-0">
                        <a href="{{ route('forms.edit', $widget) }}" wire:navigate class="font-medium text-slate-900 dark:text-slate-100 hover:text-[#0e7490]">
                            <span class="mr-1">{{ $widget->launcher_icon ?: '💬' }}</span>{{ $widget->name }}
                        </a>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            {{ $widget->leads_count }} {{ Str::plural('lead', $widget->leads_count) }} ·
                            WhatsApp: {{ $widget->whatsapp_number ?: 'sin configurar' }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                            <span><span class="font-semibold text-slate-700 dark:text-slate-200">{{ number_format($widget->views_count) }}</span> vistas</span>
                            <span><span class="font-semibold text-slate-700 dark:text-slate-200">{{ number_format($widget->submissions_count) }}</span> envíos</span>
                            @if ($widget->views_count > 0)
                                <span class="inline-flex items-center gap-1">
                                    Conversión
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 font-semibold text-green-700 dark:bg-green-900/40 dark:text-green-300">{{ $widget->conversionRate() }}%</span>
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    Rebote
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $widget->bounceRate() }}%</span>
                                </span>
                            @else
                                <span class="italic">Aún sin vistas registradas</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <button wire:click="toggle({{ $widget->id }})"
                                class="rounded-full px-3 py-1 text-xs font-medium {{ $widget->active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-slate-500 dark:text-slate-400' }}">
                            {{ $widget->active ? 'Activo' : 'Inactivo' }}
                        </button>
                        <a href="{{ route('forms.edit', $widget) }}" wire:navigate class="text-sm text-[#0e7490] hover:underline">Editar</a>
                        <button wire:click="delete({{ $widget->id }})"
                                wire:confirm="¿Eliminar este widget? Los leads ya capturados no se borran."
                                class="text-sm text-red-600 hover:underline">Eliminar</button>
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center text-slate-500 dark:text-slate-400">
                    <p>Aún no tienes widgets flotantes.</p>
                    <p class="text-sm mt-1">Crea uno para captar leads con un botón flotante en tu sitio.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
