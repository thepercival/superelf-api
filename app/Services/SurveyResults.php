<?php

declare(strict_types=1);

namespace App\Services;

use SuperElf\SurveyResponse;

/** @psalm-import-type SurveyData from Survey */
final class SurveyResults
{
    /**
     * @param SurveyData $survey
     * @param iterable<SurveyResponse> $responses
     * @return list<array{text: string, options: list<array{text: string, count: int}>}>
     */
    public function aggregate(array $survey, iterable $responses): array
    {
        $results = [];
        foreach ($survey['questions'] as $index => $question) {
            if ($question['type'] === 'open') {
                continue;
            }
            $options = Survey::getOptions($question);
            $results[$index] = [
                'text' => $question['text'],
                'options' => array_map(static fn(string $option): array => ['text' => $option, 'count' => 0], $options),
            ];
        }
        foreach ($responses as $response) {
            $answers = $response->getAnswers();
            foreach ($results as $index => &$result) {
                foreach ($result['options'] as &$option) {
                    if (($answers[$index] ?? null) === $option['text']) {
                        $option['count']++;
                    }
                }
                unset($option);
            }
            unset($result);
        }
        return array_values($results);
    }

}
