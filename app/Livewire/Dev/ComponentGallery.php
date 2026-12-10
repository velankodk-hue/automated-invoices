<?php

declare(strict_types=1);

namespace App\Livewire\Dev;

use App\Enums\Tone;
use App\Livewire\Concerns\DispatchesToasts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Every x-ui component in every state. Registered only in the local environment;
 * developer-facing, so its own text is not translated.
 */
final class ComponentGallery extends Component
{
    use DispatchesToasts;

    private const array STATUSES = ['attention', 'attention', 'queued', 'done', 'danger', 'neutral'];

    #[Url]
    public string $tab = 'overview';

    public bool $showModal = false;

    public bool $showSheet = false;

    #[Url(as: 'sheet')]
    public string $sheetTab = 'overview';

    /** @var list<string> */
    public array $selected = [];

    public bool $selectAll = false;

    public string $sortDirection = 'asc';

    public string $search = '';

    public bool $notify = true;

    public string $note = '';

    public function updatedSelectAll(bool $value): void
    {
        $this->selected = $value ? array_column($this->rows(), 'ref') : [];
    }

    public function toggleSort(): void
    {
        $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
    }

    public function slowAction(): void
    {
        usleep(1_500_000);
        $this->toast('Done.');
    }

    public function showToast(string $tone): void
    {
        $tone = Tone::coerce($tone);

        $this->toast(match ($tone) {
            Tone::Danger => 'Could not create the draft invoice.',
            Tone::Attention => '2 hires still need attention.',
            Tone::Queued => 'Re-check queued for 6 hires.',
            default => 'Draft invoice created.',
        }, $tone);
    }

    /**
     * @return list<array{ref: string, client: string, pickup: CarbonImmutable, from: string, to: string, stops: int, scope: string, minor: int|null, status: string, label: string}>
     */
    public function rows(): array
    {
        $clients = ['MONKFISH ApS', 'Elite Car and Limo Service', 'ExpatRide', 'DCP Solutions GmbH', 'Nordic Events A/S'];
        $routes = [
            ['Borgergade 11', 'Copenhagen Airport', 'dk'],
            ['Hotel Kämp', 'Keilaranta 13, Espoo', 'intl'],
            ['Hamad Airport (DOH)', 'Doha', 'intl'],
            ['Novonesis, Avedøre', 'Copenhagen Airport', 'dk'],
            ['As directed', 'TbC', 'unknown'],
        ];
        $labels = [
            'attention' => 'Client not linked',
            'queued' => 'Queued',
            'done' => 'Draft created',
            'danger' => 'Failed',
            'neutral' => 'Excluded',
        ];

        $rows = [];
        for ($i = 0; $i < 30; $i++) {
            $route = $routes[$i % 5];
            $status = self::STATUSES[$i % 6];
            $rows[] = [
                'ref' => 'H'.(1700 + $i),
                'client' => $clients[$i % 5],
                'pickup' => CarbonImmutable::parse('2026-11-20 08:00', 'UTC')->addHours($i * 17),
                'from' => $route[0],
                'to' => $route[1],
                'stops' => $i % 4 === 0 ? 3 : 0,
                'scope' => $route[2],
                'minor' => $i % 7 === 3 ? null : 8500 + ($i * 2350),
                'status' => $status,
                'label' => $labels[$status],
            ];
        }

        if ($this->sortDirection === 'desc') {
            $rows = array_reverse($rows);
        }

        return $rows;
    }

    public function render(): View
    {
        return view('livewire.dev.component-gallery', [
            'rows' => $this->rows(),
            'dstMoments' => [
                CarbonImmutable::parse('2026-03-29 00:59', 'UTC'),
                CarbonImmutable::parse('2026-03-29 01:00', 'UTC'),
                CarbonImmutable::parse('2026-10-25 00:59', 'UTC'),
                CarbonImmutable::parse('2026-10-25 01:00', 'UTC'),
            ],
        ])->title('Component gallery');
    }
}
