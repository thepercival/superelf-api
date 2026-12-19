<?php

declare(strict_types=1);

namespace SuperElf;

use SportsHelpers\Identifiable;

class SurveyResponse extends Identifiable
{
    /** @var list<string> */
    protected array $answers;

    /** @param list<string> $answers */
    public function __construct(
        protected Survey $survey,
        protected User $user,
        array $answers
    ) {
        $this->answers = $answers;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    /** @return list<string> */
    public function getAnswers(): array
    {
        return $this->answers;
    }
}
