<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel version of the All Services Units report. Takes the same data as
 * reports/csi-all-units-print.blade.php and shows the same figures and the
 * same rows, with one sheet per part of the report. Figures are written as
 * real numbers, so they can be summed and sorted.
 */
class AllUnitsExcel
{
    // Zero shows as a dash, as in the printed report.
    private const COUNT = '#,##0;-#,##0;"-"';
    private const PERCENT = '0.00%;-0.00%;"-"';
    private const DECIMAL = '0.00;-0.00;"-"';

    private const NAVY = '1B365D';
    private const BLUE = '1976D2';
    private const SERVICE = 'E6F1FF';
    private const TOTAL = 'E3F2FD';
    private const SUB_UNIT = 'F4F6F9';
    private const PSTO = 'EEFAF0';
    private const TYPE = 'FFFBE9';

    private const RATINGS = [
        'Strongly Agree' => 'strongly_agree',
        'Agree' => 'agree',
        'Neither' => 'neither',
        'Disagree' => 'disagree',
        'Strongly Disagree' => 'strongly_disagree',
    ];

    private Spreadsheet $book;
    private Worksheet $sheet;
    private int $row = 1;
    private array $data;
    private array $unitsData;

    /**
     * @param array $data    the props of the on-screen report
     * @param array $filters csi_type, selected_*, client_type, sex, age_group
     */
    public function __construct(array $data, private array $filters, private bool $alternative = false)
    {
        unset($data['request'], $data['users'], $data['assignatorees']);
        $this->data = json_decode(json_encode($data), true);
        $this->unitsData = $this->data['all_units_data']['units_data'] ?? [];
    }

    public function build(): Spreadsheet
    {
        $this->book = new Spreadsheet();
        $this->book->removeSheetByIndex(0);

        $this->summarySheet();
        $this->charterSheet();
        $this->unitsSheet();
        if (!$this->alternative) {
            $this->ratingCountsSheet();
            $this->profileSheet();
        }
        $this->commentsSheet();

        $this->book->setActiveSheetIndex(0);

        return $this->book;
    }

    private function summarySheet(): void
    {
        $this->startSheet('Summary', [58, 24, 24, 24, 18]);
        $d = $this->data;

        $this->heading('REPORT FILTERS', 5);
        foreach (['Client Type' => 'client_type', 'Sex' => 'sex', 'Age Group' => 'age_group'] as $label => $key) {
            $this->line([$label, ($this->filters[$key] ?? null) ?: 'All']);
        }

        $this->row++;
        $this->heading('OVERALL RESULTS', 5);
        $this->line(['Total Respondents', $this->number($d['total_respondents'] ?? 0)], [2 => self::COUNT]);
        $this->line(['Respondents who rated Strongly Agree or Agree', $this->number($d['total_vss_respondents'] ?? 0)], [2 => self::COUNT]);
        $this->line(['Customer Satisfaction (CSAT)', $this->percent($d['percentage_vss_respondents'] ?? 0)], [2 => self::PERCENT]);
        $this->line(['Customer Satisfaction Index (CSI)', $this->percent($d['csi_total'] ?? 0)], [2 => self::PERCENT]);
        $this->line(['Net Promoter Score (NPS)', $this->percent($d['nps_total'] ?? 0)], [2 => self::PERCENT]);
        $this->line(['Likert Scale Rating', $this->number($d['lsr_total'] ?? 0)], [2 => self::DECIMAL]);

        $all = $d['all_units_data'] ?? [];
        $totals = $all['service_totals'] ?? [];
        if (!$totals) {
            return;
        }

        $this->row++;
        $this->heading('SERVICE CATEGORY TOTALS SUMMARY', 5);
        $this->header([
            'Categories', 'Office of the Regional Director', 'Finance and Administrative Support Services',
            'Technical Operation Services', 'Total',
        ]);
        foreach ([
            ['Total Respondents', 'total_respo', $d['total_respondents'] ?? 0, false],
            ['Total No. of Strongly Agree / Agree Rating', 'strongly_agree_agree_count', $all['grand_strongly_agree_agree_count'] ?? 0, false],
            ['% SA + A', 'pct_strongly_agree_agree', $all['grand_pct_strongly_agree_agree'] ?? 0, true],
        ] as [$label, $key, $total, $isPercent]) {
            $values = array_map(
                fn ($v) => $isPercent ? $this->percent($v) : $this->number($v),
                [$totals[1][$key] ?? 0, $totals[2][$key] ?? 0, $totals[3][$key] ?? 0, $total]
            );
            $this->line([$label, ...$values], array_fill(2, 4, $isPercent ? self::PERCENT : self::COUNT));
        }
        $this->line(['Target: at least', 0.95], [2 => '0%'], self::TOTAL, true);
    }

    private function charterSheet(): void
    {
        $this->startSheet("Citizen's Charter", [8, 80, 16, 16]);
        $this->header(['', '', 'Number of Respondents', 'Percentage']);

        $questions = [
            ['CC1', 'Which of the following best describes your awareness of a CC?', [
                "I know what a CC is and I saw this office's CC",
                "I know what a CC is but I did NOT see this office's CC",
                "I learned the CC when I saw this office's CC",
                "I do not know what a CC is and I did not see one in this office. (Answer 'N/A' on CC2 and CC3)",
            ]],
            ['CC2', 'If aware of CC (answered 1-3 in CC1), would say that the CC of this was...?', [
                'Easy to see', 'Somewhat easy to see', 'Difficult to see', 'Not visible at all', 'N/A',
            ]],
            ['CC3', 'If aware of CC (answered 1-3 in CC1), how much did the CC help you in your transaction?', [
                'Helped Very Much', 'Somewhat helped', 'Did not help', 'N/A',
            ]],
        ];
        $formats = [3 => '#,##0', 4 => '0.00%'];

        foreach ($questions as [$code, $question, $answers]) {
            $key = strtolower($code);
            $counts = $this->data['cc_data'][$key . '_data'] ?? [];
            $this->line([$code, $question, '', ''], [], self::SERVICE, true);
            foreach ($answers as $i => $answer) {
                $n = $i + 1;
                $this->line([
                    $n,
                    $answer,
                    $this->number($counts["{$key}_ans{$n}"] ?? 0),
                    $this->percent($counts["{$key}_ans{$n}_pct"] ?? 0),
                ], $formats);
            }
            $total = $this->number($counts["{$key}_total"] ?? 0);
            $this->line(['', 'Total', $total, $total > 0 ? 1 : 0], $formats, self::TOTAL, true);
        }
    }

    private function unitsSheet(): void
    {
        $this->startSheet('Service Units', [62, 16, 18, 18, 18, 18, 18]);
        $d = $this->data;

        if ($this->alternative) {
            $this->header([
                'Service Unit', 'Total No. of Respondents', 'Total No. of Respondents who rated VS and S',
                'Percentage of Respondents who rated VS and S', 'Customer Satisfaction Index (CSI)',
                'Net Promoter Score', 'Likert Scale Rating (Attribute Average)',
            ]);
            $formats = [2 => self::COUNT, self::COUNT, self::PERCENT, self::PERCENT, self::PERCENT, self::DECIMAL];
        } else {
            $this->header(['Service Unit', 'Total No. of Respondents', ...array_keys(self::RATINGS)]);
            $formats = [2 => self::COUNT] + array_fill(3, 5, self::PERCENT);
        }
        $this->sheet->freezePane('B' . $this->row);

        foreach ($this->services() as $service) {
            if (empty($service['units'])) {
                continue;
            }
            $this->line([$service['services_name'] ?? '', '', '', '', '', '', ''], [], self::SERVICE, true);

            foreach ($this->serviceRows($service) as [$name, $level, $figures, $fill, $hasScores]) {
                $this->line([$name, ...$this->unitFigures($figures, $hasScores)], $formats, $fill, false, $level);
            }

            $this->line(
                [($service['services_name'] ?? '') . ' TOTAL', ...$this->serviceTotal($service['id'])],
                $formats, self::TYPE, true, 1
            );
        }

        $total = [$this->number($d['total_respondents'] ?? 0)];
        if ($this->alternative) {
            array_push(
                $total,
                $this->number($d['total_vss_respondents'] ?? 0),
                $this->percent($d['percentage_vss_respondents'] ?? 0),
                $this->percent($d['csi_total'] ?? 0),
                $this->percent($d['nps_total'] ?? 0),
                $this->number($d['lsr_total'] ?? 0),
            );
        } else {
            foreach (self::RATINGS as $key) {
                $total[] = $this->percent($d['all_units_data']['grand_pct_' . $key] ?? 0);
            }
        }
        $this->line(['TOTAL', ...$total], $formats, self::TOTAL, true);
    }

    /** The counts that the printed report draws as pie charts. */
    private function ratingCountsSheet(): void
    {
        $this->startSheet('Rating Counts', [48, 62, 16, 12, 12, 12, 16, 16]);
        $this->header(['Service', 'Unit', ...array_keys(self::RATINGS), 'Total Ratings']);
        $this->sheet->freezePane('A' . $this->row);

        foreach ($this->services() as $service) {
            foreach ($service['units'] ?? [] as $unit) {
                $figures = $this->unitsData[$service['id']][$unit['id']] ?? null;
                // Administrative support services are charted per sub-unit.
                $sources = $this->isAdminSupportUnit($unit)
                    ? array_map(
                        fn ($sub) => [$sub['sub_unit_name'] ?? '', $figures['sub_units_data'][$sub['id']] ?? null],
                        $unit['sub_units'] ?? []
                    )
                    : [[$unit['unit_name'] ?? '', $figures]];

                foreach ($sources as [$name, $row]) {
                    $counts = array_map(fn ($key) => $this->number($row[$key . '_count'] ?? 0), array_values(self::RATINGS));
                    if (($row['total_respo'] ?? 0) > 0 && array_sum($counts) > 0) {
                        $this->line(
                            [$service['services_name'] ?? '', $name, ...$counts, array_sum($counts)],
                            array_fill(3, 6, self::COUNT)
                        );
                    }
                }
            }
        }
    }

    private function profileSheet(): void
    {
        $profile = $this->data['respondent_profile'] ?? [];
        $this->startSheet('Sex and Age', [28, 14, 14, 14, 14, 14, 14]);

        foreach (['Sex' => 'sex_table', 'Age' => 'age_table'] as $heading => $table) {
            $this->header([$heading, 'External', 'External %', 'Internal', 'Internal %', 'Overall', 'Overall %']);
            foreach ($profile[$table] ?? [] as $row) {
                $values = [$row['label'] ?? ''];
                foreach (['external', 'internal', 'overall'] as $group) {
                    $values[] = $this->number($row[$group]['count'] ?? 0);
                    $values[] = $this->percent($row[$group]['pct'] ?? 0);
                }
                $this->line($values, [2 => self::COUNT, self::PERCENT, self::COUNT, self::PERCENT, self::COUNT, self::PERCENT]);
            }
            $this->row++;
        }
    }

    private function commentsSheet(): void
    {
        [$complaints, $comments] = FeedbackFilter::split($this->data['comments'] ?? []);

        $this->startSheet('Comments and Complaints', [6, 13, 38, 34, 24, 80, 15]);
        $this->header(['#', 'Type', 'Unit', 'Sub Unit', 'PSTO', 'Comment / Complaint', 'Date']);
        $first = $this->row - 1;
        $this->sheet->freezePane('A' . $this->row);

        foreach (array_merge($complaints, $comments) as $i => $row) {
            $this->line([
                $i + 1, $row['isComplaint'] ? 'Complaint' : 'Comment',
                $row['unit'], $row['subUnit'], $row['psto'], $row['text'], $row['date'],
            ]);
        }
        if ($this->row - 1 > $first) {
            $this->sheet->setAutoFilter("A{$first}:G" . ($this->row - 1));
        }
    }

    // --- the rows of the service units table, as the printed report lists them ---

    /** @return array<int, array{0: string, 1: int, 2: ?array, 3: ?string, 4: bool}> name, indent, figures, fill, has NPS and LSR */
    private function serviceRows(array $service): array
    {
        $rows = [];
        foreach ($service['units'] as $unit) {
            $isAdmin = $this->isAdminSupportUnit($unit);
            $u = $this->unitsData[$service['id']][$unit['id']] ?? null;

            if ($isAdmin) {
                $rows[] = [$unit['unit_name'] ?? '', 1, null, null, false];
            } else {
                if (($u['total_respo'] ?? 0) > 0) {
                    $rows[] = [$unit['unit_name'] ?? '', 1, $u, null, true];
                }
                foreach ($this->withData($u['unit_pstos_data'] ?? []) as $psto) {
                    $rows[] = [$psto['psto_name'] ?? 'PSTO', 2, $psto, self::PSTO, false];
                }
            }

            foreach ($unit['sub_units'] ?? [] as $subUnit) {
                $s = $u['sub_units_data'][$subUnit['id']] ?? null;
                if (($s['total_respo'] ?? 0) > 0) {
                    $rows[] = [$subUnit['sub_unit_name'] ?? '', 2, $s, self::SUB_UNIT, true];
                }
                foreach ($this->withData($s['sub_unit_types_data'] ?? []) as $type) {
                    $rows[] = [$type['type_name'] ?? '', 3, $type, self::TYPE, false];
                }
                foreach ($this->withData($s['pstos_data'] ?? []) as $psto) {
                    $rows[] = [($psto['psto_name'] ?? 'PSTO') . ' (PSTO)', 3, $psto, self::PSTO, false];
                }
            }
        }

        return $rows;
    }

    private function unitFigures(?array $row, bool $hasScores): array
    {
        // No row means a heading (Administrative Support Services): leave it blank.
        if (!$row) {
            return array_fill(0, 6, '');
        }
        $figures = [$this->number($row['total_respo'] ?? 0)];
        if (!$this->alternative) {
            foreach (self::RATINGS as $key) {
                $figures[] = $this->percent($row['pct_' . $key] ?? 0);
            }

            return $figures;
        }
        $share = $this->satisfiedShare($row);

        return [
            ...$figures, $this->satisfied($row), $share, $share,
            $hasScores ? $this->percent($row['nps'] ?? 0) : 0,
            $hasScores ? $this->number($row['lsr'] ?? 0) : 0,
        ];
    }

    private function serviceTotal($serviceId): array
    {
        $units = array_filter($this->unitsData[$serviceId] ?? [], fn ($u) => ($u['total_respo'] ?? 0) > 0);
        $sum = fn ($key) => array_sum(array_map(fn ($u) => $this->number($u[$key] ?? 0), $units));

        if ($this->alternative) {
            $total = [];
            foreach (['total_respo', 'strongly_agree_count', 'agree_count', 'na_count'] as $key) {
                $total[$key] = $sum($key);
            }

            return $this->unitFigures($total, false);
        }

        // The average of the units' percentages, as in the printed report.
        $figures = [$sum('total_respo')];
        foreach (self::RATINGS as $key) {
            $figures[] = $units ? round($sum('pct_' . $key) / count($units), 2) / 100 : 0;
        }

        return $figures;
    }

    private function satisfied(array $row): float
    {
        return $this->number($row['strongly_agree_count'] ?? 0) + $this->number($row['agree_count'] ?? 0);
    }

    private function satisfiedShare(array $row): float
    {
        $rated = $this->number($row['total_respo'] ?? 0) - $this->number($row['na_count'] ?? 0);

        return $rated > 0 ? $this->satisfied($row) / $rated : 0;
    }

    private function services(): array
    {
        $services = $this->data['services_units'] ?? [];

        return $services['data'] ?? $services;
    }

    private function withData(array $rows): array
    {
        return array_filter($rows, fn ($row) => ($row['total_respo'] ?? 0) > 0);
    }

    private function isAdminSupportUnit(array $unit): bool
    {
        $name = strtolower($unit['unit_name'] ?? '');

        return str_contains($name, 'admin support')
            || (str_contains($name, 'administrative') && str_contains($name, 'support'));
    }

    private function number($value): float
    {
        // Some figures arrive as text from number_format(), such as "1,234.50".
        $value = is_string($value) ? str_replace(',', '', $value) : $value;

        return is_numeric($value) ? (float) $value : 0;
    }

    private function percent($value): float
    {
        return $this->number($value) / 100;
    }

    private function period(): string
    {
        $year = $this->filters['selected_year'] ?? '';

        return match ($this->filters['csi_type'] ?? '') {
            'By Quarter' => 'FOR THE ' . ($this->filters['selected_quarter'] ?? '') . " {$year}",
            'By Year/Annual' => "FOR THE YEAR {$year}",
            default => 'FOR THE MONTH OF ' . ($this->filters['selected_month'] ?? '') . " {$year}",
        };
    }

    // --- writing ---

    private function startSheet(string $title, array $widths): void
    {
        $this->sheet = $this->book->createSheet();
        $this->sheet->setTitle($title);
        foreach ($widths as $i => $width) {
            $this->sheet->getColumnDimensionByColumn($i + 1)->setWidth($width);
        }
        $this->sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $region = $this->data['region'] ?? [];
        $office = trim('DOST ' . ($region['short_name'] ?? $region['code'] ?? $region['name'] ?? ''));
        $this->sheet->setCellValueExplicit('A1', "{$office} Customer Satisfaction Feedback", DataType::TYPE_STRING);
        $this->sheet->setCellValueExplicit('A2', "{$title} - " . $this->period(), DataType::TYPE_STRING);
        $this->sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $this->row = 4;
    }

    private function heading(string $text, int $columns): void
    {
        $this->line([$text, ...array_fill(0, $columns - 1, '')], [], self::NAVY, true);
    }

    private function header(array $labels): void
    {
        $this->line($labels, [], self::BLUE, true);
        $range = 'A' . ($this->row - 1) . ':' . Coordinate::stringFromColumnIndex(count($labels)) . ($this->row - 1);
        $this->sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /** Writes one row. $formats is number formats by column number, from 1. */
    private function line(array $values, array $formats = [], ?string $fill = null, bool $bold = false, int $indent = 0): void
    {
        foreach (array_values($values) as $i => $value) {
            // Text is always written as text: a comment that starts with "="
            // must not become a formula.
            $this->sheet->setCellValueExplicit(
                [$i + 1, $this->row],
                $value,
                is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC
            );
        }

        $style = [
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A6B4C4']]],
            'font' => ['bold' => $bold],
        ];
        if ($fill) {
            $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]];
            if (in_array($fill, [self::NAVY, self::BLUE], true)) {
                $style['font']['color'] = ['rgb' => 'FFFFFF'];
            }
        }
        $last = Coordinate::stringFromColumnIndex(count($values));
        $this->sheet->getStyle("A{$this->row}:{$last}{$this->row}")->applyFromArray($style);

        foreach ($formats as $column => $format) {
            $cell = $this->sheet->getStyle([$column, $this->row]);
            $cell->getNumberFormat()->setFormatCode($format);
            $cell->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        if ($indent) {
            $this->sheet->getStyle("A{$this->row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent($indent * 2);
        }
        $this->row++;
    }
}
