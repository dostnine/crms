<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The figures behind the dashboard's charts, for one period.
 *
 * A rate_score of 6 is the form's "N/A" answer, not a score, so it is left out
 * of every average and percentage here.
 */
class DashboardCharts
{
    public const NOT_APPLICABLE = 6;

    private const TOP_UNITS = 10;

    // Forms filled in before the brackets changed still carry the old ones.
    private const AGE_ORDER = ['19 or lower', '20-34', '35-49', '50-59', '50-64', '60+', '65+', 'Prefer not to say'];

    // Short forms of the answers on the survey form, by stored value.
    private const CHARTER = [
        1 => ['title' => 'Awareness (CC1)', 'answers' => [
            1 => 'Knew it and saw it here',
            2 => 'Knew it, did not see it here',
            3 => 'Learned of it here',
            4 => 'Does not know it',
        ]],
        2 => ['title' => 'Visibility (CC2)', 'answers' => [
            1 => 'Easy to see',
            2 => 'Somewhat easy to see',
            3 => 'Difficult to see',
            4 => 'Not visible at all',
            5 => 'N/A',
        ]],
        3 => ['title' => 'Helpfulness (CC3)', 'answers' => [
            1 => 'Helped very much',
            2 => 'Somewhat helped',
            3 => 'Did not help',
            4 => 'N/A',
        ]],
    ];

    public function __construct(private ?Carbon $start, private ?Carbon $end)
    {
    }

    public function all(): array
    {
        return [
            'trend' => $this->trend(),
            'dimensions' => $this->dimensions(),
            'units' => $this->units(),
            'recommendation' => $this->recommendation(),
            'charter' => $this->charter(),
            'profile' => $this->profile(),
        ];
    }

    private function query(string $table)
    {
        return DB::table($table)
            ->when($this->start, fn ($q) => $q->where("$table.created_at", '>=', $this->start))
            ->when($this->end, fn ($q) => $q->where("$table.created_at", '<=', $this->end));
    }

    /**
     * Surveys and average rating over the period, by day or month
     * depending on how long it is (surveys carry a date, not a time). Empty steps are kept: a month without
     * surveys is a zero, not a gap that closes up.
     */
    private function trend(): array
    {
        $now = Carbon::now();
        $dates = $this->query('c_s_f_forms')->selectRaw('MIN(created_at) as first, MAX(created_at) as last')->first();
        $first = $dates->first;

        if (!$first) {
            return ['step' => 'month', 'points' => []];
        }

        // An open start, or one long before the first survey, begins at the data.
        $from = $this->start && $this->start->diffInDays($first) < 366 ? $this->start->copy() : Carbon::parse($first);
        // Up to today, or to the last survey if one is dated ahead: the cards count
        // it too. A year is the limit, so a mistyped date can't stretch the chart.
        $to = $now->copy()->max(Carbon::parse($dates->last)->min($now->copy()->addYear()));
        $to = $this->end ? $to->min($this->end) : $to;
        $days = $from->diffInDays($to);

        [$step, $sql, $php, $label] = match (true) {
            $days <= 62 => ['day', '%Y-%m-%d', 'Y-m-d', 'M j'],
            default => ['month', '%Y-%m', 'Y-m', 'M Y'],
        };

        $surveys = $this->query('c_s_f_forms')
            ->selectRaw("DATE_FORMAT(created_at, '$sql') as step, COUNT(*) as n")
            ->groupBy('step')
            ->pluck('n', 'step');
        $ratings = $this->query('customer_attribute_ratings')
            ->where('rate_score', '<', self::NOT_APPLICABLE)
            ->selectRaw("DATE_FORMAT(created_at, '$sql') as step, AVG(rate_score) as average")
            ->groupBy('step')
            ->pluck('average', 'step');

        $points = [];
        for ($at = $from->copy()->startOf($step); $at->lte($to); $at->add(1, $step)) {
            $key = $at->format($php);
            $points[] = [
                'label' => $at->format($label),
                // The step we are still in has not collected all its surveys.
                'partial' => $key === $now->format($php),
                'surveys' => (int) ($surveys[$key] ?? 0),
                'average' => isset($ratings[$key]) ? round((float) $ratings[$key], 2) : null,
            ];
        }

        return ['step' => $step, 'points' => $points];
    }

    /** How each service quality dimension was scored, best average first. */
    private function dimensions(): array
    {
        $names = DB::table('dimensions')->pluck('name', 'id');

        return $this->query('customer_attribute_ratings')
            ->where('rate_score', '<', self::NOT_APPLICABLE)
            ->groupBy('dimension_id')
            ->selectRaw('dimension_id, COUNT(*) as total, AVG(rate_score) as average,
                SUM(rate_score = 5) as very_satisfied, SUM(rate_score = 4) as satisfied,
                SUM(rate_score = 3) as neutral, SUM(rate_score < 3) as dissatisfied')
            ->orderByDesc('average')
            ->get()
            ->map(fn ($r) => [
                'label' => $names[$r->dimension_id] ?? 'Dimension ' . $r->dimension_id,
                'total' => (int) $r->total,
                'average' => round((float) $r->average, 2),
                'counts' => [(int) $r->very_satisfied, (int) $r->satisfied, (int) $r->neutral, (int) $r->dissatisfied],
            ])
            ->all();
    }

    /** Surveys per unit: the busiest ones, the rest as one row. */
    private function units(): array
    {
        $rows = $this->query('c_s_f_forms')
            ->leftJoin('units as u', 'u.id', '=', 'c_s_f_forms.unit_id')
            ->groupBy('u.id', 'u.unit_name')
            ->selectRaw("COALESCE(u.unit_name, 'No unit') as label, COUNT(*) as value")
            ->orderByDesc('value')
            ->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);

        // One leftover unit takes no more room than an "Other" row would.
        if ($rows->count() <= self::TOP_UNITS + 1) {
            return $rows->all();
        }

        $rest = $rows->slice(self::TOP_UNITS);

        return $rows->take(self::TOP_UNITS)
            ->push(['label' => 'Other units (' . $rest->count() . ')', 'value' => $rest->sum('value'), 'muted' => true])
            ->all();
    }

    /** Likelihood to recommend, 1-10, split the way the CSI reports split it. */
    private function recommendation(): array
    {
        $counts = $this->query('customer_recommendation_ratings')
            ->groupBy('recommend_rate_score')
            ->selectRaw('recommend_rate_score as score, COUNT(*) as n')
            ->pluck('n', 'score');

        $total = (int) $counts->sum();
        $promoters = (int) $counts->filter(fn ($n, $score) => $score >= 7)->sum();
        $pct = fn (int $n) => $total ? round($n / $total * 100, 1) : 0;

        return [
            'total' => $total,
            'promoters' => $pct($promoters),
            'detractors' => $pct($total - $promoters),
            'nps' => $total ? round(($promoters - ($total - $promoters)) / $total * 100, 1) : 0,
            'scores' => array_map(fn ($s) => ['label' => (string) $s, 'value' => (int) ($counts[$s] ?? 0)], range(1, 10)),
        ];
    }

    /** Answers to the three Citizen's Charter questions. */
    private function charter(): array
    {
        $counts = $this->query('customer_c_c_ratings')
            ->groupBy('cc_id', 'answer')
            ->selectRaw('cc_id, answer, COUNT(*) as n')
            ->get()
            ->groupBy('cc_id')
            ->map(fn ($rows) => $rows->pluck('n', 'answer'));

        $questions = [];
        foreach (self::CHARTER as $id => $question) {
            $rows = [];
            foreach ($question['answers'] as $answer => $label) {
                $rows[] = [
                    'label' => $label,
                    'value' => (int) ($counts[$id][$answer] ?? 0),
                    'muted' => $label === 'N/A',
                ];
            }
            $questions[] = ['title' => $question['title'], 'rows' => $rows];
        }

        return $questions;
    }

    /** Who answered: client type, sex and age group. */
    private function profile(): array
    {
        $count = fn (string $column) => $this->query('customers')
            ->groupBy('label')
            ->selectRaw("COALESCE(NULLIF($column, ''), 'Not stated') as label, COUNT(*) as value")
            ->orderByDesc('value')
            ->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);

        $position = fn ($row) => ($i = array_search($row['label'], self::AGE_ORDER, true)) === false ? 99 : $i;

        return [
            ['title' => 'Client type', 'rows' => $count('client_type')->all()],
            ['title' => 'Sex', 'rows' => $count('sex')->all()],
            ['title' => 'Age group', 'rows' => $count('age_group')->sortBy($position)->values()->all()],
        ];
    }
}
