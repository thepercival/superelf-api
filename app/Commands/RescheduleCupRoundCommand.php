<?php

declare(strict_types=1);

namespace App\Commands;

use App\Command;
use App\Repositories\PoolRepository;
use App\Repositories\Sports\AgainstGameRepository;
use App\Services\CupRoundRescheduler;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Sports\Competition;
use Sports\Game\State;
use SuperElf\Competitions\BaseCreator;
use SuperElf\League;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class RescheduleCupRoundCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private PoolRepository $poolRepository;
    private AgainstGameRepository $gameRepository;

    public function __construct(ContainerInterface $container)
    {
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->poolRepository = $container->get(PoolRepository::class);
        $this->gameRepository = $container->get(AgainstGameRepository::class);
        parent::__construct($container);
    }

    protected function configure(): void
    {
        $this->setName('app:reschedule-cup-round')
            ->setDescription('Move an unstarted cup round for all pools (preview by default)');
        $this->addOption('league', null, InputOption::VALUE_REQUIRED, 'Source league');
        $this->addOption('season', null, InputOption::VALUE_REQUIRED, 'Season');
        $this->addOption('from', null, InputOption::VALUE_REQUIRED, 'Current game rounds, e.g. 17,18,19');
        $this->addOption('to', null, InputOption::VALUE_REQUIRED, 'New game rounds, e.g. 22,23,24');
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Apply the changes');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $from = $this->parseRounds($input->getOption('from'));
        $to = $this->parseRounds($input->getOption('to'));
        if ($to[0] <= $from[count($from) - 1]) {
            throw new \InvalidArgumentException('Target rounds must follow the source rounds');
        }

        $config = $this->inputHelper->getCompetitionConfigFromInput($input);
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $source = $config->getSourceCompetition();
            $this->lockCompetitionGames($source);
            $now = new \DateTimeImmutable();
            foreach (array_merge($from, $to) as $number) {
                $games = $this->gameRepository->getCompetitionGames($source, null, $number);
                if ($games === []) {
                    throw new \RuntimeException("Source competition has no games for game round $number");
                }
                foreach ($games as $game) {
                    if ($game->getState() !== State::Created || $game->getStartDateTime() <= $now) {
                        throw new \RuntimeException("Source game round $number has already started");
                    }
                }
            }
            foreach ($to as $number) {
                if ($config->getTransferPeriod()->getViewPeriod()->getGameRound($number) === null
                    && $config->getAssemblePeriod()->getViewPeriod()->getGameRound($number) === null) {
                    throw new \RuntimeException("Target game round $number is not in a view period");
                }
            }

            $rescheduler = new CupRoundRescheduler();
            $plan = [];
            foreach ($this->poolRepository->findBy(['competitionConfig' => $config]) as $pool) {
                $cup = $pool->getCompetition(League::Cup);
                if ($cup === null) {
                    continue;
                }
                $this->lockCompetitionGames($cup);
                $poolPlan = $rescheduler->plan($this->gameRepository->getCompetitionGames($cup), $from, $to);
                if ($poolPlan !== []) {
                    $output->writeln(sprintf('%s: %d games', $pool->getName(), count($poolPlan)));
                    array_push($plan, ...$poolPlan);
                }
            }
            if ($plan === []) {
                throw new \RuntimeException('No cup games found for the source game rounds');
            }
            $output->writeln(sprintf(
                '%s -> %s: %d games',
                implode(',', $from),
                implode(',', $to),
                count($plan)
            ));

            if ($input->getOption('apply') === true) {
                foreach ($plan as $entry) {
                    $game = $entry['game'];
                    $updated = $connection->executeStatement(
                        'UPDATE againstGames SET gameRoundNumber = ? WHERE id = ? AND gameRoundNumber = ? AND state = ?',
                        [$entry['target'], $game->getId(), $game->getGameRoundNumber(), State::Created->value]
                    );
                    if ($updated !== 1) {
                        throw new \RuntimeException('Cup game changed during rescheduling');
                    }
                }
                $connection->commit();
                $output->writeln('Changes applied.');
            } else {
                $output->writeln('Preview only; use --apply to save.');
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
        return self::SUCCESS;
    }

    /** @return list<int> */
    private function parseRounds(mixed $value): array
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $value)) {
            throw new \InvalidArgumentException('Game rounds must be comma-separated positive integers');
        }
        $rounds = array_map('intval', explode(',', $value));
        $sorted = $rounds;
        sort($sorted);
        if (count($rounds) !== BaseCreator::NrOfAgainstGamesPerRound
            || $rounds !== $sorted || count(array_unique($rounds)) !== count($rounds)) {
            throw new \InvalidArgumentException('Provide three distinct game rounds in ascending order');
        }
        return $rounds;
    }

    private function lockCompetitionGames(Competition $competition): void
    {
        $this->entityManager->getConnection()->executeQuery(
            'SELECT ag.id FROM againstGames ag JOIN competitionSports cs ON cs.id = ag.competitionSportId'
            . ' WHERE cs.competitionId = ? FOR UPDATE',
            [$competition->getId()]
        )->fetchFirstColumn();
    }
}
