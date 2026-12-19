<?php

declare(strict_types=1);

namespace App\Services;

/**
 * @psalm-type SurveyQuestion = array{text: string, type: 'yesno'|'choice'|'open', options?: list<string>}
 * @psalm-type SurveyData = array{title: string, intro?: string, start: string, end: string, questions: non-empty-list<SurveyQuestion>}
 */
final class Survey
{
    /** @param SurveyData $survey */
    public function isActive(array $survey, \DateTimeImmutable $now): bool
    {
        if ($now < new \DateTimeImmutable($survey['start']) || $now >= new \DateTimeImmutable($survey['end'])) {
            return false;
        }
        return true;
    }

    /** @psalm-assert SurveyData $survey */
    public function validateConfiguration(mixed $survey): void
    {
        if (!is_array($survey) || !isset($survey['title'], $survey['start'], $survey['end'], $survey['questions'])
            || array_key_exists('id', $survey)
            || !is_string($survey['title']) || trim($survey['title']) === ''
            || !is_string($survey['start']) || !is_string($survey['end'])
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D', $survey['start'])
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D', $survey['end'])
            || !is_array($survey['questions']) || !array_is_list($survey['questions'])
            || count($survey['questions']) < 1 || count($survey['questions']) > 5) {
            throw new \InvalidArgumentException('Ongeldige enquêteconfiguratie');
        }
        if (array_key_exists('intro', $survey)) {
            if (!is_string($survey['intro'])) {
                throw new \InvalidArgumentException('De introtekst moet tekst zijn');
            }
            $length = preg_match_all('/./us', $survey['intro']);
            if ($length === false || $length > 500) {
                throw new \InvalidArgumentException('De introtekst mag maximaal 500 tekens bevatten');
            }
        }
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $survey['start']);
        $startErrors = \DateTimeImmutable::getLastErrors();
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $survey['end']);
        $endErrors = \DateTimeImmutable::getLastErrors();
        if ($start === false || $end === false
            || ($startErrors !== false && ($startErrors['warning_count'] > 0 || $startErrors['error_count'] > 0))
            || ($endErrors !== false && ($endErrors['warning_count'] > 0 || $endErrors['error_count'] > 0))) {
            throw new \InvalidArgumentException('Ongeldige enquêteperiode');
        }
        if ($start >= $end) {
            throw new \InvalidArgumentException('De enquête moet eindigen na de start');
        }
        $open = 0;
        foreach ($survey['questions'] as $question) {
            if (!is_array($question) || !isset($question['text'], $question['type'])
                || !is_string($question['text']) || trim($question['text']) === ''
                || !in_array($question['type'], ['yesno', 'choice', 'open'], true)) {
                throw new \InvalidArgumentException('Ongeldige enquêtevraag');
            }
            if ($question['type'] === 'open' && ++$open > 1) {
                throw new \InvalidArgumentException('Maximaal één open vraag is toegestaan');
            }
            if ($question['type'] === 'choice') {
                /** @var mixed $options */
                $options = $question['options'] ?? null;
                if (!is_array($options) || !array_is_list($options)) {
                    throw new \InvalidArgumentException('Een keuzevraag moet twee tot drie eigen antwoorden hebben');
                }
                self::validateChoiceOptions($options);
            }
        }
    }

    /**
     * @param SurveyQuestion $question
     * @return list<string>
     */
    public static function getOptions(array $question): array
    {
        if ($question['type'] === 'yesno') {
            return ['Eens', 'Oneens', 'Geen mening'];
        }
        if ($question['type'] !== 'choice') {
            throw new \LogicException('Een open vraag heeft geen antwoordopties');
        }
        $options = $question['options'] ?? throw new \LogicException('Antwoordopties ontbreken');
        self::validateChoiceOptions($options);
        return [...$options, 'Geen mening'];
    }

    /** @param list<mixed> $options */
    private static function validateChoiceOptions(array $options): void
    {
        if (count($options) < 2 || count($options) > 3) {
            throw new \InvalidArgumentException('Een keuzevraag moet twee tot drie eigen antwoorden hebben');
        }
        foreach ($options as $option) {
            if (!is_string($option) || trim($option) === '') {
                throw new \InvalidArgumentException('Een antwoordoptie moet tekst bevatten');
            }
            if (strcasecmp(trim($option), 'Geen mening') === 0) {
                throw new \InvalidArgumentException('Geen mening wordt automatisch toegevoegd');
            }
        }
        if (count(array_unique($options)) !== count($options)) {
            throw new \InvalidArgumentException('Antwoordopties moeten uniek zijn');
        }
    }

    /**
     * @param SurveyData $survey
     * @return list<string>
     */
    public function validateAnswers(array $survey, mixed $answers): array
    {
        if (!is_array($answers) || !array_is_list($answers) || count($answers) !== count($survey['questions'])) {
            throw new \InvalidArgumentException('Beantwoord alle vragen');
        }
        $validated = [];
        foreach ($survey['questions'] as $index => $question) {
            $answer = $answers[$index];
            if (!is_string($answer) || trim($answer) === '') {
                throw new \InvalidArgumentException('Beantwoord alle vragen');
            }
            $answer = trim($answer);
            if ($question['type'] === 'open') {
                $length = preg_match_all('/./us', $answer);
                if ($length === false || $length > 200) {
                    throw new \InvalidArgumentException('Een open antwoord mag maximaal 200 tekens bevatten');
                }
            } else {
                $options = self::getOptions($question);
                if (!in_array($answer, $options, true)) {
                    throw new \InvalidArgumentException('Ongeldig antwoord');
                }
            }
            $validated[] = $answer;
        }
        return $validated;
    }
}
