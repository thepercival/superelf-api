<?php

declare(strict_types=1);

namespace App\Commands;

use App\Command;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use SuperElf\Survey;
use SuperElf\SurveyResponse;
use App\Services\SurveyResults;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SurveyResultsCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(ContainerInterface $container)
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager = $entityManager;
        parent::__construct($container);
    }

    #[\Override]
    protected function configure(): void
    {
        $this->setName('app:survey-results')->setDescription('List surveys or show totals and open answers');
        $this->addOption('survey', null, InputOption::VALUE_REQUIRED, 'Survey ID; omit to list surveys');
        parent::configure();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $surveyId = $input->getOption('survey');
        if ($surveyId === null) {
            foreach ($this->entityManager->getRepository(Survey::class)->findBy([], ['start' => 'DESC']) as $survey) {
                $definition = $survey->getDefinition();
                $output->writeln(sprintf('%s | %s - %s | %s', (string)$survey->getId(),
                    $definition['start'], $definition['end'], $definition['title']), OutputInterface::OUTPUT_RAW);
            }
            return self::SUCCESS;
        }
        if (!is_string($surveyId) || !ctype_digit($surveyId) || (int)$surveyId < 1) {
            throw new \InvalidArgumentException('Geef een geldige --survey op');
        }
        $survey = $this->entityManager->getRepository(Survey::class)->find((int)$surveyId);
        if ($survey === null) {
            throw new \InvalidArgumentException('Enquête niet gevonden');
        }
        $responses = $this->entityManager->getRepository(SurveyResponse::class)->findBy([
            'survey' => $survey,
        ]);
        $definition = $survey->getDefinition();
        $output->writeln(sprintf('%s: %d antwoorden', $definition['title'], count($responses)), OutputInterface::OUTPUT_RAW);
        foreach ((new SurveyResults())->aggregate($definition, $responses) as $result) {
            $output->writeln($result['text'], OutputInterface::OUTPUT_RAW);
            foreach ($result['options'] as $option) {
                $output->writeln(sprintf('  %s: %d', $option['text'], $option['count']), OutputInterface::OUTPUT_RAW);
            }
        }
        foreach ($definition['questions'] as $index => $question) {
            if ($question['type'] !== 'open') {
                continue;
            }
            $output->writeln($question['text'], OutputInterface::OUTPUT_RAW);
            foreach ($responses as $response) {
                $answer = $response->getAnswers()[$index];
                $output->writeln('  ' . $response->getUser()->getName() . ': '
                    . json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
            }
        }
        return self::SUCCESS;
    }
}
