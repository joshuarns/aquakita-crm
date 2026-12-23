<?php

use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\FormView;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Analítica web del embudo de formularios: vistas (impresiones) → leads,
 * con tasa de conversión y de rebote, tendencia diaria y desgloses por
 * formulario y por página de origen. Estilo panel de analítica.
 */
new #[Layout('layouts.app')] class extends Component
{
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        if ($this->from === '' || $this->to === '') {
            $this->to = now()->toDateString();
            $this->from = now()->subDays(29)->toDateString();
        }
    }

    /** Fija un rango de los últimos N días (presets tipo analítica). */
    public function preset(int $days): void
    {
        $this->to = now()->toDateString();
        $this->from = now()->subDays($days - 1)->toDateString();
    }

    /** @return array{from: Carbon, to: Carbon} */
    private function bounds(): array
    {
        $from = Carbon::parse($this->from ?: now()->subDays(29)->toDateString())->startOfDay();
        $to = Carbon::parse($this->to ?: now()->toDateString())->startOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Serie diaria de vistas y leads dentro del rango.
     *
     * @return array{days: array<int, string>, views: array<int, int>, leads: array<int, int>}
     */
    #[Computed]
    public function chart(): array
    {
        ['from' => $from, 'to' => $to] = $this->bounds();

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $days[] = $d->toDateString();
        }

        $viewsByDay = FormView::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('day, SUM(views) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $leadsByDay = Lead::query()
            ->whereBetween('created_at', [$from->toDateString().' 00:00:00', $to->toDateString().' 23:59:59'])
            ->selectRaw('DATE(created_at) as d, COUNT(*) as total')
            ->groupBy('d')
            ->pluck('total', 'd');

        $views = [];
        $leads = [];
        foreach ($days as $day) {
            $views[] = (int) ($viewsByDay[$day] ?? 0);
            $leads[] = (int) ($leadsByDay[$day] ?? 0);
        }

        return ['days' => $days, 'views' => $views, 'leads' => $leads];
    }

    /**
     * Totales del rango y variación contra el periodo anterior de igual longitud.
     *
     * @return array<string, int|float|null>
     */
    #[Computed]
    public function summary(): array
    {
        $chart = $this->chart();
        $views = array_sum($chart['views']);
        $leads = array_sum($chart['leads']);
        $len = max(1, count($chart['days']));

        ['from' => $from] = $this->bounds();
        $prevTo = $from->copy()->subDay();
        $prevFrom = $prevTo->copy()->subDays($len - 1);

        $prevViews = (int) FormView::query()
            ->whereBetween('day', [$prevFrom->toDateString(), $prevTo->toDateString()])
            ->sum('views');

        $prevLeads = Lead::query()
            ->whereBetween('created_at', [$prevFrom->toDateString().' 00:00:00', $prevTo->toDateString().' 23:59:59'])
            ->count();

        $conv = $views > 0 ? round(min(100, $leads / $views * 100), 1) : 0.0;
        $bounce = $views > 0 ? round(max(0, 100 - $conv), 1) : 0.0;
        $prevConv = $prevViews > 0 ? round(min(100, $prevLeads / $prevViews * 100), 1) : 0.0;

        return [
            'views' => $views,
            'leads' => $leads,
            'conv' => $conv,
            'bounce' => $bounce,
            'views_delta' => $this->delta($views, $prevViews),
            'leads_delta' => $this->delta($leads, $prevLeads),
            'conv_delta' => $this->delta($conv, $prevConv),
        ];
    }

    /** Variación porcentual contra el periodo anterior (null si no hay base). */
    private function delta(float $current, float $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100);
    }

    /**
     * Desglose por formulario: vistas, envíos, conversión y rebote.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    #[Computed]
    public function byForm(): \Illuminate\Support\Collection
    {
        ['from' => $from, 'to' => $to] = $this->bounds();

        $views = FormView::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('lead_form_id, SUM(views) as total')
            ->groupBy('lead_form_id')
            ->pluck('total', 'lead_form_id');

        $leads = Lead::query()
            ->whereNotNull('lead_form_id')
            ->whereBetween('created_at', [$from->toDateString().' 00:00:00', $to->toDateString().' 23:59:59'])
            ->selectRaw('lead_form_id, COUNT(*) as total')
            ->groupBy('lead_form_id')
            ->pluck('total', 'lead_form_id');

        $ids = $views->keys()->merge($leads->keys())->unique()->filter()->values();
        $names = LeadForm::whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($views, $leads, $names) {
            $v = (int) ($views[$id] ?? 0);
            $l = (int) ($leads[$id] ?? 0);

            return (object) [
                'name' => $names[$id] ?? 'Formulario eliminado',
                'views' => $v,
                'leads' => $l,
                'conv' => $v > 0 ? round(min(100, $l / $v * 100), 1) : 0.0,
                'bounce' => $v > 0 ? round(max(0, 100 - min(100, $l / $v * 100)), 1) : 0.0,
            ];
        })->sortByDesc('views')->values();
    }

    /**
     * Top de páginas de origen por vistas, con su conversión.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    #[Computed]
    public function byLanding(): \Illuminate\Support\Collection
    {
        ['from' => $from, 'to' => $to] = $this->bounds();

        $views = FormView::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->where('landing', '!=', '')
            ->selectRaw('landing, SUM(views) as total')
            ->groupBy('landing')
            ->pluck('total', 'landing');

        $leads = Lead::query()
            ->whereNotNull('landing')
            ->whereBetween('created_at', [$from->toDateString().' 00:00:00', $to->toDateString().' 23:59:59'])
            ->selectRaw('landing, COUNT(*) as total')
            ->groupBy('landing')
            ->pluck('total', 'landing');

        $keys = $views->keys()->merge($leads->keys())->unique()->filter()->values();

        return $keys->map(function ($landing) use ($views, $leads) {
            $v = (int) ($views[$landing] ?? 0);
            $l = (int) ($leads[$landing] ?? 0);

            return (object) [
                'landing' => $landing,
                'views' => $v,
                'leads' => $l,
                'conv' => $v > 0 ? round(min(100, $l / $v * 100), 1) : 0.0,
            ];
        })->sortByDesc('views')->take(8)->values();
    }

    public function with(): array
    {
        return [
            'activePreset' => $this->currentPreset(),
        ];
    }

    /** Preset activo (7/30/90) si el rango coincide y termina hoy; si no, null. */
    private function currentPreset(): ?int
    {
        if ($this->to !== now()->toDateString()) {
            return null;
        }

        $len = Carbon::parse($this->from)->diffInDays(Carbon::parse($this->to)) + 1;

        return in_array($len, [7, 30, 90], true) ? $len : null;
    }
}; ?>

<div class="py-8" x-data>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        {{-- Encabezado + rango --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between mb-6">
            <div>
                <p class="eyebrow">Análisis</p>
                <h2 class="text-xl font-bold text-slate-900 dark:text-white">Métricas web</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Vistas, leads y conversión de tus formularios.</p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <div class="inline-flex rounded-lg border border-slate-200 dark:border-slate-700 p-0.5">
                    @foreach ([7 => '7 días', 30 => '30 días', 90 => '90 días'] as $days => $label)
                        <button wire:click="preset({{ $days }})"
                                class="rounded-md px-3 py-1.5 text-xs font-medium transition {{ $activePreset === $days ? 'bg-[#0e7490] text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' }}">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
                <div>
                    <label class="block text-[11px] text-slate-500 dark:text-slate-400">Desde</label>
                    <input type="date" wire:model.live="from" class="input text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[11px] text-slate-500 dark:text-slate-400">Hasta</label>
                    <input type="date" wire:model.live="to" class="input text-sm py-1.5">
                </div>
            </div>
        </div>

        {{-- Resumen estilo Lighthouse: anillo de conversión + métricas con estado --}}
        @php
            $s = $this->summary;
            $hasData = $s['views'] > 0;

            // Umbrales de conversión de un formulario web (orientativos):
            // bueno ≥ 5%, aceptable ≥ 2%, bajo < 2%.
            $convColor = '#94a3b8';
            $convTone = 'text-slate-400';
            $convLabel = 'Sin datos';
            if ($hasData) {
                if ($s['conv'] >= 5) {
                    $convColor = '#16a34a'; $convTone = 'text-green-600 dark:text-green-400'; $convLabel = 'Buena';
                } elseif ($s['conv'] >= 2) {
                    $convColor = '#f59e0b'; $convTone = 'text-amber-500'; $convLabel = 'Aceptable';
                } else {
                    $convColor = '#ef4444'; $convTone = 'text-red-500'; $convLabel = 'Baja';
                }
            }

            // Geometría del anillo (donut).
            $r = 54; $circ = 2 * M_PI * $r;
            $pct = max(0, min(100, $s['conv']));
            $offset = $circ * (1 - $pct / 100);

            $deltaBadge = function (?float $d) {
                if ($d === null) {
                    return ['', ''];
                }
                $arrow = $d > 0 ? '▲' : ($d < 0 ? '▼' : '•');
                $tone = $d == 0 ? 'text-slate-400' : ($d > 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400');
                return [$arrow.' '.abs($d).'%', $tone];
            };

            $rows = [
                ['Vistas', number_format($s['views']), $deltaBadge($s['views_delta']), '#0e7490', 'Impresiones del formulario'],
                ['Leads', number_format($s['leads']), $deltaBadge($s['leads_delta']), '#0e7490', 'Formularios enviados'],
                ['Rebote', $s['bounce'].'%', [null, ''], '#cbd5e1', 'Vieron y no enviaron'],
            ];
        @endphp
        <div class="card card-pad mb-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                {{-- Anillo de conversión --}}
                <div class="flex flex-col items-center justify-center text-center">
                    <div class="relative" style="width:160px;height:160px">
                        <svg viewBox="0 0 120 120" class="w-full h-full -rotate-90">
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-800" stroke-width="10" />
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="{{ $convColor }}" stroke-width="10" stroke-linecap="round"
                                    stroke-dasharray="{{ round($circ, 2) }}" stroke-dashoffset="{{ round($offset, 2) }}" />
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-4xl font-bold {{ $convTone }}">{{ $s['conv'] }}%</span>
                            <span class="text-[11px] font-medium uppercase tracking-wide text-slate-400 dark:text-slate-500">Conversión</span>
                        </div>
                    </div>
                    <p class="mt-3 text-sm font-semibold {{ $convTone }}">{{ $convLabel }}</p>
                    <div class="mt-2 flex items-center gap-3 text-[11px] text-slate-400 dark:text-slate-500">
                        <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-red-500"></span>&lt; 2%</span>
                        <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-500"></span>2–5%</span>
                        <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-green-600"></span>≥ 5%</span>
                    </div>
                </div>

                {{-- Métricas con estado --}}
                <div class="md:border-l md:border-slate-100 md:dark:border-slate-800 md:pl-6">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-3">Métricas</p>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($rows as [$label, $value, $delta, $dot, $hint])
                            <li class="flex items-center justify-between py-3">
                                <span class="flex items-center gap-2.5">
                                    <span class="h-2.5 w-2.5 rounded-full" style="background: {{ $dot }}"></span>
                                    <span>
                                        <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">{{ $label }}</span>
                                        <span class="block text-[11px] text-slate-400 dark:text-slate-500">{{ $hint }}</span>
                                    </span>
                                </span>
                                <span class="text-right">
                                    <span class="block text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $value }}</span>
                                    @if ($delta[0])
                                        <span class="block text-[11px] font-semibold {{ $delta[1] }}">{{ $delta[0] }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>

        {{-- Gráfica de tendencia --}}
        @php
            $chart = $this->chart;
            $days = $chart['days'];
            $viewsSeries = $chart['views'];
            $leadsSeries = $chart['leads'];
            $n = count($days);

            $W = 760; $H = 260;
            $padL = 10; $padR = 10; $padT = 16; $padB = 28;
            $innerW = $W - $padL - $padR;
            $innerH = $H - $padT - $padB;
            $max = max(1, max($viewsSeries ?: [0]), max($leadsSeries ?: [0]));
            $stepX = $n > 1 ? $innerW / ($n - 1) : 0;

            $mapPoints = function (array $series) use ($n, $padL, $padT, $innerH, $max, $stepX) {
                $pts = [];
                foreach ($series as $i => $val) {
                    $x = $padL + ($i * $stepX);
                    $y = $padT + $innerH - ($val / $max * $innerH);
                    $pts[] = round($x, 1).','.round($y, 1);
                }
                return $pts;
            };

            $viewsPts = $mapPoints($viewsSeries);
            $leadsPts = $mapPoints($leadsSeries);
            $baseline = $padT + $innerH;
            $areaView = $n > 0 ? 'M'.$padL.','.$baseline.' L'.implode(' L', $viewsPts).' L'.round($padL + ($n - 1) * $stepX, 1).','.$baseline.' Z' : '';

            // Etiquetas de eje X: ~6 fechas equiespaciadas.
            $labelIdx = [];
            $ticks = min($n, 6);
            if ($ticks > 1) {
                for ($t = 0; $t < $ticks; $t++) {
                    $labelIdx[] = (int) round($t * ($n - 1) / ($ticks - 1));
                }
            } elseif ($n === 1) {
                $labelIdx = [0];
            }
        @endphp
        <div class="card card-pad mb-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">Tendencia diaria</h3>
                <div class="flex items-center gap-4 text-xs text-slate-500 dark:text-slate-400">
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-[#0e7490]"></span>Vistas</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>Leads</span>
                </div>
            </div>

            @if ($s['views'] === 0 && $s['leads'] === 0)
                <div class="py-16 text-center text-sm text-slate-400 dark:text-slate-500">
                    Sin datos en este periodo todavía.
                </div>
            @else
                <svg viewBox="0 0 {{ $W }} {{ $H }}" class="w-full" style="height:260px" preserveAspectRatio="none">
                    {{-- Líneas guía horizontales --}}
                    @for ($g = 0; $g <= 4; $g++)
                        @php $gy = $padT + ($innerH * $g / 4); @endphp
                        <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $W - $padR }}" y2="{{ $gy }}"
                              stroke="currentColor" class="text-slate-200 dark:text-slate-700" stroke-width="1" />
                    @endfor

                    {{-- Área + línea de vistas --}}
                    @if ($areaView)
                        <path d="{{ $areaView }}" fill="#0e7490" fill-opacity="0.10" />
                    @endif
                    @if (count($viewsPts) > 1)
                        <polyline points="{{ implode(' ', $viewsPts) }}" fill="none" stroke="#0e7490" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                    @endif

                    {{-- Línea de leads --}}
                    @if (count($leadsPts) > 1)
                        <polyline points="{{ implode(' ', $leadsPts) }}" fill="none" stroke="#10b981" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                    @endif

                    {{-- Puntos del último valor --}}
                    @if ($n >= 1)
                        @php
                            [$lvx, $lvy] = explode(',', $viewsPts[$n - 1]);
                            [$llx, $lly] = explode(',', $leadsPts[$n - 1]);
                        @endphp
                        <circle cx="{{ $lvx }}" cy="{{ $lvy }}" r="3" fill="#0e7490" />
                        <circle cx="{{ $llx }}" cy="{{ $lly }}" r="3" fill="#10b981" />
                    @endif

                    {{-- Etiquetas de fecha --}}
                    @foreach ($labelIdx as $i)
                        @php $lx = $padL + ($i * $stepX); @endphp
                        <text x="{{ round($lx, 1) }}" y="{{ $H - 8 }}"
                              class="fill-slate-400 dark:fill-slate-500" font-size="11"
                              text-anchor="{{ $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle') }}">
                            {{ \Illuminate\Support\Carbon::parse($days[$i])->translatedFormat('d M') }}
                        </text>
                    @endforeach
                </svg>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Por formulario --}}
            <div class="card card-pad">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200 mb-4">Por formulario</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800">
                                <th class="py-2 pr-3">Formulario</th>
                                <th class="py-2 px-2 text-right">Vistas</th>
                                <th class="py-2 px-2 text-right">Leads</th>
                                <th class="py-2 pl-2 text-right">Conv.</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($this->byForm as $row)
                                <tr>
                                    <td class="py-2 pr-3 text-slate-900 dark:text-slate-100 max-w-[130px] truncate">{{ $row->name }}</td>
                                    <td class="py-2 px-2 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($row->views) }}</td>
                                    <td class="py-2 px-2 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($row->leads) }}</td>
                                    <td class="py-2 pl-2 text-right tabular-nums font-semibold {{ $row->views > 0 ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400' }}">
                                        {{ $row->views > 0 ? $row->conv.'%' : '—' }}
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-400 dark:text-slate-500">Sin datos en el periodo.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Top páginas de origen --}}
            <div class="card card-pad">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200 mb-4">Páginas de origen</h3>
                @php $topMax = max(1, optional($this->byLanding->first())->views ?? 1); @endphp
                <ul class="space-y-3">
                    @forelse ($this->byLanding as $row)
                        <li>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="truncate text-slate-700 dark:text-slate-300" title="{{ $row->landing }}">{{ \Illuminate\Support\Str::after($row->landing, '://') }}</span>
                                <span class="shrink-0 tabular-nums text-slate-500 dark:text-slate-400">
                                    {{ number_format($row->views) }} vistas · <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $row->views > 0 ? $row->conv.'%' : '—' }}</span>
                                </span>
                            </div>
                            <div class="mt-1 h-1.5 w-full rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="h-1.5 rounded-full bg-[#0e7490]" style="width: {{ round($row->views / $topMax * 100) }}%"></div>
                            </div>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-slate-400 dark:text-slate-500">Aún sin páginas de origen registradas.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
