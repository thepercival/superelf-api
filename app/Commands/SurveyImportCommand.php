<?php

declare(strict_types=1);

namespace App\Commands;

use App\Command;
use App\Services\Survey as SurveyValidator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use SuperElf\Survey;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class SurveyImportCommand extends Command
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
        $this->setName('app:survey-import')->setDescription('Import a survey from a JSON file');
        $this->addOption('date', null, InputOption::VALUE_REQUIRED, 'Bestandsdatum YYYY-MM-DD (standaard vandaag, Nederlandse tijd)');
        $this->addOption('id', null, InputOption::VALUE_REQUIRED, 'Update this survey before it starts');
        parent::configure();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $date = $input->getOption('date');
        $id = $input->getOption('id');
        if (($date !== null && !is_string($date))
            || ($id !== null && (!is_string($id) || !ctype_digit($id) || (int)$id < 1))) {
            throw new \InvalidArgumentException('Geef een geldige --date en eventueel een geldige --id op');
        }
        $file = self::importFile($date, new \DateTimeImmutable());
        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException('Enquêtebestand niet gevonden of niet leesbaar: ' . $file);
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Het enquêtebestand kan niet worden gelezen: ' . $file);
        }
        /** @var mixed $definition */
        $definition = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        (new SurveyValidator())->validateConfiguration($definition);
        $now = new \DateTimeImmutable();
        $survey = $id === null ? null : $this->entityManager->find(Survey::class, (int)$id);
        if ($id !== null && $survey === null) {
            throw new \InvalidArgumentException('Enquête niet gevonden');
        }
        if ($survey !== null && ($survey->getStart() <= $now || new \DateTimeImmutable($definition['start']) <= $now)) {
            throw new \InvalidArgumentException('Wijzigen kan alleen vóór de bestaande en de nieuwe start');
        }
        $candidate = new Survey($definition);
        foreach ($this->entityManager->getRepository(Survey::class)->findAll() as $existing) {
            if ($survey !== null && $existing->getId() === $survey->getId()) {
                continue;
            }
            if ($candidate->overlaps($existing)) {
                throw new \InvalidArgumentException('De enquêteperiode overlapt met enquête ' . (string)$existing->getId());
            }
        }
        if ($survey === null) {
            $survey = $candidate;
            $this->entityManager->persist($survey);
        } else {
            $survey->setDefinition($definition);
        }
        $this->entityManager->flush();
        $output->writeln('Enquête opgeslagen met id ' . (string)$survey->getId());
        return self::SUCCESS;
    }

    public static function importFile(?string $date, \DateTimeImmutable $now): string
    {
        $timezone = new \DateTimeZone('Europe/Amsterdam');
        $date ??= $now->setTimezone($timezone)->format('Y-m-d');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($parsed === false || $parsed->format('Y-m-d') !== $date
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new \InvalidArgumentException('De bestandsdatum moet een geldige datum in YYYY-MM-DD zijn');
        }
        return dirname(__DIR__, 2) . '/surveys/survey-' . $date . '.json';
    }
}
