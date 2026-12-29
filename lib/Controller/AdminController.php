<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Controller;

use OCA\SecretSanta\AppInfo\Application;
use OCA\SecretSanta\Service\ListService;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IDBConnection;
use OCP\IRequest;

final class AdminController extends OCSController {
	public function __construct(IRequest $request, private IDBConnection $db, private \OCA\SecretSanta\Db\SecretSantaListMapper $mapper, private ListService $lists) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** All lists, only for administrators as NoAdminRequired is not set */
	#[ApiRoute(verb: 'GET', url: '/api/v1/admin/lists')]
	public function lists(): DataResponse {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from(\OCA\SecretSanta\Db\SecretSantaListMapper::TABLE_NAME)->orderBy('id');
		$ids = array_map(static fn (array $row): string => (string)$row['id'], $qb->executeQuery()->fetchAll());
		return new DataResponse(array_map($this->lists->serialize(...), $this->mapper->getListsByIds($ids)));
	}
}
