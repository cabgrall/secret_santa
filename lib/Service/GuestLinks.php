<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Service;

use OCA\SecretSanta\Db\Participant;
use OCA\SecretSanta\Db\ParticipantMapper;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;

/** Personal secret links of guests. A new email address invalidates the old link. */
final class GuestLinks {
	public function __construct(
		private IDBConnection $db,
		private ISecureRandom $random,
		private IURLGenerator $urls,
	) {
	}

	public function getLink(Participant $guest): string {
		$id = $guest->getId();
		$email = $guest->getEmail() ?? '';
		$qb = $this->db->getQueryBuilder();
		$qb->select('token', 'email')->from('secret_santa_tokens')->where($qb->expr()->eq('participant_id', $qb->createNamedParameter($id)));
		$row = $qb->executeQuery()->fetch();
		if ($row !== false && $row['email'] === $email) {
			$token = $row['token'];
		} else {
			$qb = $this->db->getQueryBuilder();
			$qb->delete('secret_santa_tokens')->where($qb->expr()->eq('participant_id', $qb->createNamedParameter($id)))->executeStatement();
			$qb = $this->db->getQueryBuilder();
			$qb->select('list_id')->from(ParticipantMapper::TABLE_NAME)->where($qb->expr()->eq('id', $qb->createNamedParameter($id)));
			$listId = $qb->executeQuery()->fetchOne();
			$token = $this->random->generate(48, ISecureRandom::CHAR_ALPHANUMERIC);
			$qb = $this->db->getQueryBuilder();
			$qb->insert('secret_santa_tokens')->values(array_map(
				static fn ($v) => $qb->createNamedParameter($v),
				['participant_id' => $id, 'list_id' => $listId, 'token' => $token, 'email' => $email],
			))->executeStatement();
		}
		return $this->urls->linkToRouteAbsolute('secret_santa.page.guest', ['token' => $token]);
	}

	/** @return array{participant_id: int|string, list_id: int|string}|null */
	public function find(string $token): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('participant_id', 'list_id')->from('secret_santa_tokens')->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
		$row = $qb->executeQuery()->fetch();
		return $row === false ? null : $row;
	}
}
