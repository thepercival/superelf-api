<?php

declare(strict_types=1);

namespace SuperElf\Tests;

use App\Services\Survey;
use App\Services\SurveyResults;
use App\Commands\SurveyImportCommand;
use PHPUnit\Framework\TestCase;
use SuperElf\Survey as SurveyEntity;
use SuperElf\SurveyResponse;
use SuperElf\User;

final class SurveyTest extends TestCase
{
    /** @return array<string, mixed> */
    private function survey(): array
    {
        return [
            'title' => 'Enquête',
            'start' => '2026-01-01T00:00:00+01:00',
            'end' => '2026-02-01T00:00:00+01:00',
            'questions' => [
                ['type' => 'yesno', 'text' => 'Vraag 1'],
                ['type' => 'choice', 'text' => 'Vraag 2', 'options' => ['A', 'B', 'C']],
                ['type' => 'open', 'text' => 'Vraag 3'],
            ],
        ];
    }

    public function testValidatesAnswersAndUnicodeLimit(): void
    {
        $service = new Survey();
        $survey = $this->survey();
        $service->validateConfiguration($survey);
        $answer = str_repeat('😀', 200);
        self::assertSame(['Eens', 'C', $answer], $service->validateAnswers($survey, ['Eens', 'C', $answer]));
        self::assertSame(['Geen mening', 'Geen mening', 'tekst'],
            $service->validateAnswers($survey, ['Geen mening', 'Geen mening', 'tekst']));
        $this->expectException(\InvalidArgumentException::class);
        $service->validateAnswers($survey, ['Eens', 'C', $answer . '😀']);
    }

    public function testRejectsInvalidChoice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateAnswers($this->survey(), ['Eens', 'E', 'tekst']);
    }

    public function testRejectsOldYesNoAnswer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateAnswers($this->survey(), ['Ja', 'A', 'tekst']);
    }

    public function testRejectsFourOwnChoiceOptions(): void
    {
        $survey = $this->survey();
        $survey['questions'][1]['options'][] = 'D';
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateConfiguration($survey);
    }

    public function testRejectsExplicitNoOpinionChoice(): void
    {
        $survey = $this->survey();
        $survey['questions'][1]['options'] = ['A', ' geen mening '];
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Geen mening wordt automatisch toegevoegd');
        (new Survey())->validateConfiguration($survey);
    }

    public function testOptionalIntroHasUnicodeCharacterLimit(): void
    {
        $service = new Survey();
        $survey = $this->survey();
        $service->validateConfiguration($survey);
        $survey['intro'] = str_repeat('😀', 499) . "\n";
        $service->validateConfiguration($survey);
        $survey['intro'] .= 'é';
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('De introtekst mag maximaal 500 tekens bevatten');
        $service->validateConfiguration($survey);
    }

    public function testIntroMustBeText(): void
    {
        $survey = $this->survey();
        $survey['intro'] = null;
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('De introtekst moet tekst zijn');
        (new Survey())->validateConfiguration($survey);
    }

    public function testRejectsMissingAnswer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateAnswers($this->survey(), ['Eens', 'A']);
    }

    public function testRejectsSecondOpenQuestion(): void
    {
        $survey = $this->survey();
        $survey['questions'][] = ['type' => 'open', 'text' => 'Nog een'];
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateConfiguration($survey);
    }

    public function testRejectsMoreThanFiveQuestions(): void
    {
        $survey = $this->survey();
        $survey['questions'] = array_fill(0, 6, ['type' => 'yesno', 'text' => 'Vraag']);
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateConfiguration($survey);
    }

    public function testPeriodIncludesStartAndExcludesEnd(): void
    {
        $service = new Survey();
        $survey = $this->survey();
        self::assertFalse($service->isActive($survey, new \DateTimeImmutable('2025-12-31T23:59:59+01:00')));
        self::assertTrue($service->isActive($survey, new \DateTimeImmutable('2026-01-01T00:00:00+01:00')));
        self::assertTrue($service->isActive($survey, new \DateTimeImmutable('2026-01-31T23:59:59+01:00')));
        self::assertFalse($service->isActive($survey, new \DateTimeImmutable('2026-02-01T00:00:00+01:00')));
    }

    public function testRejectsInvalidCalendarDate(): void
    {
        $survey = $this->survey();
        $survey['start'] = '2026-02-31T00:00:00+01:00';
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateConfiguration($survey);
    }

    public function testImportDoesNotAcceptId(): void
    {
        $survey = $this->survey();
        $survey['id'] = '123';
        $this->expectException(\InvalidArgumentException::class);
        (new Survey())->validateConfiguration($survey);
    }

    public function testCombinedResultsExcludeOpenAnswers(): void
    {
        $survey = $this->survey();
        $entity = new SurveyEntity($survey);
        $responses = [
            new SurveyResponse($entity, $this->createStub(User::class), ['Eens', 'A', 'geheim A']),
            new SurveyResponse($entity, $this->createStub(User::class), ['Oneens', 'Geen mening', 'geheim B']),
            new SurveyResponse($entity, $this->createStub(User::class), ['Geen mening', 'A', 'geheim C']),
        ];
        self::assertSame([
            ['text' => 'Vraag 1', 'options' => [
                ['text' => 'Eens', 'count' => 1], ['text' => 'Oneens', 'count' => 1],
                ['text' => 'Geen mening', 'count' => 1],
            ]],
            ['text' => 'Vraag 2', 'options' => [
                ['text' => 'A', 'count' => 2], ['text' => 'B', 'count' => 0],
                ['text' => 'C', 'count' => 0], ['text' => 'Geen mening', 'count' => 1],
            ]],
        ], (new SurveyResults())->aggregate($survey, $responses));
    }

    public function testResultsWithNoResponses(): void
    {
        $survey = $this->survey();
        $result = (new SurveyResults())->aggregate($survey, []);
        self::assertCount(2, $result);
        self::assertSame(0, $result[0]['options'][0]['count']);
    }

    public function testPeriodsOverlapButMayTouch(): void
    {
        $definition = $this->survey();
        $first = new SurveyEntity($definition);
        $definition['start'] = '2026-02-01T00:00:00+01:00';
        $definition['end'] = '2026-03-01T00:00:00+01:00';
        self::assertFalse($first->overlaps(new SurveyEntity($definition)));
        $definition['start'] = '2026-01-31T23:59:59+01:00';
        self::assertTrue($first->overlaps(new SurveyEntity($definition)));
        $definition['start'] = '2026-02-01T00:00:00+02:00';
        self::assertTrue($first->overlaps(new SurveyEntity($definition)));
        $definition['start'] = '2026-01-10T00:00:00+01:00';
        $definition['end'] = '2026-01-11T00:00:00+01:00';
        self::assertTrue($first->overlaps(new SurveyEntity($definition)));
    }

    public function testImportFilenameUsesDutchDateAndExplicitDate(): void
    {
        $now = new \DateTimeImmutable('2026-12-18T23:30:00Z');
        $directory = dirname(__DIR__, 2) . '/surveys/';
        self::assertSame($directory . 'survey-2026-12-19.json', SurveyImportCommand::importFile(null, $now));
        self::assertSame($directory . 'survey-2026-02-28.json', SurveyImportCommand::importFile('2026-02-28', $now));
        $summer = new \DateTimeImmutable('2026-06-18T22:30:00Z');
        self::assertSame($directory . 'survey-2026-06-19.json', SurveyImportCommand::importFile(null, $summer));
    }

    public function testImportFilenameRejectsInvalidDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SurveyImportCommand::importFile('2026-02-29', new \DateTimeImmutable());
    }

    public function testImportFilenameRejectsPathTraversal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SurveyImportCommand::importFile('../2026-12-19', new \DateTimeImmutable());
    }
}
