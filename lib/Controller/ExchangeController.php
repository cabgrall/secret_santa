<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Controller;

use OCA\SecretSanta\AppInfo\Application;
use OCA\SecretSanta\Exception\InvalidInputException;
use OCA\SecretSanta\Service\ExchangeService;
use OCA\SecretSanta\Service\ListService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

final class ExchangeController extends OCSController {
	public function __construct(IRequest $request, private ExchangeService $exchange, private ListService $listService, private ?string $userId) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/exchange')]
	public function overview(): DataResponse {
		return new DataResponse($this->exchange->overview((string)$this->userId));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 3600)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/exchange/{listId}', requirements: ['listId' => '\\d+'])]
	public function write(string $listId, string $kind, string $body): DataResponse {
		try {
			$this->exchange->write((string)$this->userId, $listId, $kind, $body);
		} catch (DoesNotExistException) {
			throw new OCSNotFoundException();
		} catch (InvalidInputException $error) {
			throw new OCSBadRequestException($error->getHint());
		}
		return new DataResponse([]);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/exchange/{listId}/deadline', requirements: ['listId' => '\\d+'])]
	public function getDeadline(string $listId): DataResponse {
		try {
			$this->listService->get($listId, (string)$this->userId);
		} catch (DoesNotExistException) {
			throw new OCSNotFoundException();
		}
		return new DataResponse(['deadline' => $this->exchange->getDeadline($listId)]);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/exchange/{listId}/deadline', requirements: ['listId' => '\\d+'])]
	public function setDeadline(string $listId, string $deadline): DataResponse {
		try {
			$this->exchange->setDeadline($this->listService->get($listId, (string)$this->userId), $deadline);
		} catch (DoesNotExistException) {
			throw new OCSNotFoundException();
		} catch (InvalidInputException $error) {
			throw new OCSBadRequestException($error->getHint());
		}
		return new DataResponse([]);
	}
}
