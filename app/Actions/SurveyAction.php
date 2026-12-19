<?php

declare(strict_types=1);

namespace App\Actions;

use App\Response\ErrorResponse;
use App\Services\Survey;
use App\Services\SurveyResults;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use JMS\Serializer\SerializerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface;
use SuperElf\Survey as SurveyEntity;
use SuperElf\SurveyResponse;
use SuperElf\User;

final class SurveyAction extends Action
{
    public function __construct(
        LoggerInterface $logger,
        SerializerInterface $serializer,
        private EntityManagerInterface $entityManager,
        private Survey $survey
    ) {
        parent::__construct($logger, $serializer);
    }

    public function fetch(Request $request, Response $response): Response
    {
        try {
            $survey = $this->latestSurvey();
            $now = new \DateTimeImmutable();
            /** @var User $user */
            $user = $request->getAttribute('user');
            $definition = $survey?->getDefinition();
            if ($definition !== null) {
                foreach ($definition['questions'] as &$question) {
                    if ($question['type'] !== 'open') {
                        $question['options'] = Survey::getOptions($question);
                    }
                }
                unset($question);
            }
            $data = $survey === null || $definition === null ? null : [
                'survey' => ['id' => (string)$survey->getId()] + $definition,
                'active' => $this->survey->isActive($survey->getDefinition(), $now),
                'answered' => $this->hasAnswered($survey, $user),
            ];
            return $this->respondWithJson($response, json_encode($data, JSON_THROW_ON_ERROR))
                ->withHeader('Cache-Control', 'no-store');
        } catch (\Throwable $exception) {
            $this->logger->error('Enquête ophalen mislukt: ' . $exception->getMessage());
            return new ErrorResponse('De enquête kan niet worden opgehaald', 500);
        }
    }

    public function results(Request $request, Response $response): Response
    {
        try {
            $survey = $this->latestSurvey();
            if ($survey === null) {
                return new ErrorResponse('De enquête is niet beschikbaar', 404);
            }
            $params = $request->getQueryParams();
            if (($params['id'] ?? null) !== (string)$survey->getId()) {
                return new ErrorResponse('De enquête is gewijzigd', 409);
            }
            /** @var User $user */
            $user = $request->getAttribute('user');
            if (!$this->hasAnswered($survey, $user)) {
                return new ErrorResponse('Vul eerst de enquête in', 403);
            }
            $responses = $this->entityManager->getRepository(SurveyResponse::class)
                ->findBy(['survey' => $survey]);
            $results = (new SurveyResults())->aggregate($survey->getDefinition(), $responses);
            return $this->respondWithJson($response, json_encode($results, JSON_THROW_ON_ERROR))
                ->withHeader('Cache-Control', 'no-store');
        } catch (\Throwable $exception) {
            $this->logger->error('Enquêteresultaten ophalen mislukt: ' . $exception->getMessage());
            return new ErrorResponse('De enquêteresultaten konden niet worden opgehaald', 500);
        }
    }

    public function add(Request $request, Response $response): Response
    {
        try {
            $data = json_decode((string)$request->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $survey = $this->latestSurvey();
            if ($survey === null || !$this->survey->isActive($survey->getDefinition(), new \DateTimeImmutable())
                || !is_array($data) || ($data['id'] ?? null) !== (string)$survey->getId()) {
                throw new \InvalidArgumentException('De enquête is niet meer beschikbaar');
            }
            /** @var User $user */
            $user = $request->getAttribute('user');
            if ($this->hasAnswered($survey, $user)) {
                return new ErrorResponse('Je hebt deze enquête al ingevuld', 409);
            }
            $answers = $this->survey->validateAnswers($survey->getDefinition(), $data['answers'] ?? null);
            $this->entityManager->persist(new SurveyResponse($survey, $user, $answers));
            $this->entityManager->flush();
            return $this->respondWithJson($response, '{}');
        } catch (UniqueConstraintViolationException $exception) {
            return new ErrorResponse('Je hebt deze enquête al ingevuld', 409);
        } catch (\InvalidArgumentException | \JsonException $exception) {
            return new ErrorResponse($exception->getMessage(), 422, $this->logger);
        } catch (\Throwable $exception) {
            $this->logger->error('Enquête opslaan mislukt: ' . $exception->getMessage());
            return new ErrorResponse('De antwoorden konden niet worden opgeslagen', 500);
        }
    }

    private function latestSurvey(): ?SurveyEntity
    {
        /** @var SurveyEntity|null $survey */
        $survey = $this->entityManager->createQueryBuilder()
            ->select('s')->from(SurveyEntity::class, 's')
            ->where('s.start <= :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('s.start', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        return $survey;
    }

    private function hasAnswered(SurveyEntity $survey, User $user): bool
    {
        return $this->entityManager->getRepository(SurveyResponse::class)
            ->findOneBy(['survey' => $survey, 'user' => $user]) !== null;
    }
}
