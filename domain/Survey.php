<?php

declare(strict_types=1);

namespace SuperElf;

use SportsHelpers\Identifiable;

/** @psalm-import-type SurveyData from \App\Services\Survey */
class Survey extends Identifiable
{
    /** @var SurveyData */
    protected array $definition;
    protected \DateTimeImmutable $start;
    protected \DateTimeImmutable $end;

    /** @param SurveyData $definition */
    public function __construct(array $definition)
    {
        $this->setDefinition($definition);
    }

    /** @param SurveyData $definition */
    public function setDefinition(array $definition): void
    {
        $this->definition = $definition;
        $utc = new \DateTimeZone('UTC');
        $this->start = (new \DateTimeImmutable($definition['start']))->setTimezone($utc);
        $this->end = (new \DateTimeImmutable($definition['end']))->setTimezone($utc);
    }

    /** @return SurveyData */
    public function getDefinition(): array
    {
        return $this->definition;
    }

    public function getStart(): \DateTimeImmutable
    {
        return $this->start;
    }

    public function getEnd(): \DateTimeImmutable
    {
        return $this->end;
    }

    public function overlaps(Survey $other): bool
    {
        return $this->start < $other->end && $this->end > $other->start;
    }
}
