<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = CarbonImmutable::today('Asia/Manila');
        $month = $today->startOfMonth();
        $monthInput = $request->query('month');

        if (is_string($monthInput) && preg_match('/^([1-9][0-9]{3})-(0[1-9]|1[0-2])$/D', $monthInput)
            && (int) substr($monthInput, 0, 4) < 9999) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $monthInput, 'Asia/Manila');
        }

        $selectedDay = $today->isSameMonth($month) ? $today : $month;
        $dayInput = $request->query('day');
        if (is_string($dayInput) && preg_match('/^'.preg_quote($month->format('Y-m'), '/').'-(0[1-9]|[12][0-9]|3[01])$/D', $dayInput)) {
            $candidate = $month->setDay((int) substr($dayInput, -2));
            if ($candidate->format('Y-m-d') === $dayInput) {
                $selectedDay = $candidate;
            }
        }

        $gridStart = $month->startOfWeek(CarbonInterface::SUNDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonInterface::SATURDAY)->startOfDay();
        $orders = JobOrder::with('assignees:id,name,position')
            ->when(! $request->user()->is_admin, fn (Builder $query): Builder => $query
                ->whereHas('assignees', fn (Builder $query): Builder => $query->whereKey($request->user()->id)))
            ->where('due_date', '>=', $gridStart->toDateString())
            ->where('due_date', '<', $gridEnd->addDay()->toDateString())
            ->orderBy('title')->orderBy('id')->get();

        /** @var array<string, list<array{job: JobOrder}>> $events */
        $events = [];
        $totals = ['due' => 0];
        foreach ($orders as $order) {
            $date = $order->due_date->toDateString();
            $events[$date][] = ['job' => $order];
            if (str_starts_with($date, $month->format('Y-m'))) {
                $totals['due']++;
            }
        }

        $days = [];
        for ($day = $gridStart; $day->lte($gridEnd); $day = $day->addDay()) {
            $dayEvents = $events[$day->toDateString()] ?? [];
            $days[] = [
                'date' => $day,
                'due' => count($dayEvents),
            ];
        }

        return view('admin-dashboard', [
            'calendarMonth' => $month,
            'calendarToday' => $today,
            'calendarSelectedDay' => $selectedDay,
            'calendarWeeks' => array_chunk($days, 7),
            'calendarEvents' => $events[$selectedDay->toDateString()] ?? [],
            'calendarTotals' => $totals,
        ]);
    }
}
