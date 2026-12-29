<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Controller;

use OCA\SecretSanta\AppInfo\Application;
use OCA\SecretSanta\Exception\InvalidInputException;
use OCA\SecretSanta\Service\ExchangeService;
use OCA\SecretSanta\Service\GuestLinks;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/** Access for guests, the secret token is the only authentication */
final class GuestController extends OCSController {
	public function __construct(IRequest $request, private ExchangeService $exchange, private GuestLinks $links) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 600)]
	#[BruteForceProtection(action: 'secret_santa_guest')]
	#[ApiRoute(verb: 'GET', url: '/api/v1/guest/{token}')]
	public function show(string $token): DataResponse {
		$guest = $this->links->find($token);
		if ($guest === null) {
			return $this->denied();
		}
		try {
			return new DataResponse(['entry' => $this->exchange->guestView((string)$guest['list_id'], (string)$guest['participant_id'])]);
		} catch (DoesNotExistException) {
			return $this->denied();
		}
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 3600)]
	#[BruteForceProtection(action: 'secret_santa_guest')]
	#[ApiRoute(verb: 'POST', url: '/api/v1/guest/{token}')]
	public function write(string $token, string $kind, string $body): DataResponse {
		$guest = $this->links->find($token);
		if ($guest === null) {
			return $this->denied();
		}
		try {
			$this->exchange->writeAs((string)$guest['participant_id'], (string)$guest['list_id'], $kind, $body);
		} catch (DoesNotExistException) {
			return $this->denied();
		} catch (InvalidInputException $error) {
			throw new OCSBadRequestException($error->getHint());
		}
		return new DataResponse([]);
	}

	private function denied(): DataResponse {
		$response = new DataResponse([], 404);
		$response->throttle();
		return $response;
	}
}
