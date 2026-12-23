<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AssessmentAnalytics
{
    /** @return array{count: int, student_count: int, average: float|null, distribution: array<string, int>, items: array<int, array{prompt: string, average: float|null, full_credit: int, count: int}>} */
    public function summarize(User $teacher, Assessment $assessment): array
    {
        Gate::forUser($teacher)->authorize('manage', $assessment);
        $distribution = ['0–49' => 0, '50–69' => 0, '70–84' => 0, '85–100' => 0];
        $items = [];
        foreach ($assessment->question_snapshot ?? [] as $item) {
            $items[$item['id']] = ['prompt' => $item['prompt'], 'average' => null, 'full_credit' => 0, 'count' => 0];
        }
        $totals = [];
        $count = 0;
        $sum = 0.0;
        $attempts = AssessmentAttempt::query()->where('assessment_id', $assessment->id)
            ->where('status', 'released')->whereNotNull('released_at')->whereNotNull('score');

        $studentCount = (clone $attempts)->distinct()->count('student_id');
        foreach ($attempts->lazyById(250) as $attempt) {
            $max = array_sum(array_column($attempt->items, 'weight'));
            if ($max <= 0) {
                continue;
            }
            $percentage = 100 * $attempt->score / $max;
            $bucket = match (true) {
                $percentage < 50 => '0–49',
                $percentage < 70 => '50–69',
                $percentage < 85 => '70–84',
                default => '85–100',
            };
            $distribution[$bucket]++;
            $count++;
            $sum += $percentage;
            foreach ($attempt->items as $item) {
                $id = $item['id'];
                $score = $attempt->item_scores[$id] ?? null;
                if ($score === null || ! isset($items[$id]) || $item['weight'] <= 0) {
                    continue;
                }
                $items[$id]['count']++;
                $items[$id]['full_credit'] += (int) ($score === $item['weight']);
                $totals[$id] = ($totals[$id] ?? 0.0) + (100 * $score / $item['weight']);
            }
        }
        foreach ($items as $id => &$item) {
            if ($item['count'] > 0) {
                $item['average'] = round($totals[$id] / $item['count'], 1);
            }
        }
        unset($item);

        return ['count' => $count, 'student_count' => $studentCount, 'average' => $count === 0 ? null : round($sum / $count, 1), 'distribution' => $distribution, 'items' => $items];
    }
}
