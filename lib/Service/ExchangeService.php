<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Service;

use OCA\SecretSanta\Db\DrawMapper;
use OCA\SecretSanta\Db\PairingMapper;
use OCA\SecretSanta\Db\ParticipantMapper;
use OCA\SecretSanta\Db\SecretSantaList;
use OCA\SecretSanta\Db\SecretSantaListMapper;
use OCA\SecretSanta\Exception\InvalidInputException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Letters and anonymous messages. kind: "letter" and "child" are written by the receiver, "santa" by the giver.
 */
final class ExchangeService {
	public function __construct(
		private IDBConnection $db,
		private IGroupManager $groups,
		private SecretSantaListMapper $lists,
		private DrawMapper $draws,
		private PairingMapper $pairings,
		private ParticipantMapper $participants,
		private ParticipantService $participantService,
		private ListService $listService,
		private NotificationService $mails,
		private LoggerInterface $logger,
		private IL10N $l10n,
	) {
	}

	public function overview(string $userId): array {
		$isAdmin = $this->groups->isAdmin($userId);
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('list_id')->from(DrawMapper::TABLE_NAME);
		$out = [];
		foreach ($qb->executeQuery()->fetchAll() as $row) {
			$list = $this->lists->getList((string)$row['list_id']);
			$draw = $this->draws->getLatestDraw($list);
			if ($draw === null) {
				continue;
			}
			$people = $this->people($list);
			$myId = null;
			foreach ($people as $id => $participant) {
				if ($participant->getUserId() === $userId) {
					$myId = (string)$id;
				}
			}
			if ($myId === null && !$isAdmin) {
				continue;
			}
			$out[] = $this->entry($list, $draw, $people, $myId, $isAdmin);
		}
		return $out;
	}

	/** The page of a guest, null before the first draw */
	public function guestView(string $listId, string $participantId): ?array {
		$list = $this->lists->getList($listId);
		$draw = $this->draws->getLatestDraw($list);
		$people = $this->people($list);
		if (!isset($people[$participantId])) {
			throw new DoesNotExistException('Unknown participant');
		}
		return $draw === null ? null : $this->entry($list, $draw, $people, $participantId, false);
	}

	private function entry(SecretSantaList $list, $draw, array $people, ?string $myId, bool $isAdmin): array {
		$name = fn (string $id): string => $this->participantService->serialize($people[$id])['displayName'];
		$me = $myId === null ? null : ['myLetter' => $this->letter($list->getId(), $myId), 'theirName' => null, 'theirLetter' => null, 'santaChat' => null, 'childChat' => null];
		$pairs = [];
		foreach ($this->pairings->getPairings($draw) as $p) {
			if (!isset($people[$p->giverId], $people[$p->receiverId])) {
				continue;
			}
			if ($p->giverId === $myId) {
				$me['theirName'] = $name($p->receiverId);
				$me['theirLetter'] = $this->letter($list->getId(), $p->receiverId);
				$me['childChat'] = $this->messages($draw->getId(), $p->giverId);
			}
			// never send anything identifying the santa of this participant
			if ($p->receiverId === $myId) {
				$me['santaChat'] = $this->messages($draw->getId(), $p->giverId);
			}
			if ($isAdmin) {
				$pairs[] = ['giver' => $name($p->giverId), 'receiver' => $name($p->receiverId), 'letter' => $this->letter($list->getId(), $p->receiverId), 'chat' => $this->messages($draw->getId(), $p->giverId)];
			}
		}
		$deadline = $this->getDeadline($list->getId());
		return [
			'listId' => (string)$list->getId(),
			'name' => $list->getName(),
			'archived' => $list->getArchivedAt() !== null,
			'deadline' => $deadline,
			'locked' => $this->isLocked($deadline),
			'me' => $me,
			'pairs' => $isAdmin ? $pairs : null,
		];
	}

	public function getDeadline(string $listId): ?string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('deadline')->from('secret_santa_dates')
			->where($qb->expr()->eq('list_id', $qb->createNamedParameter($listId)));
		$value = $qb->executeQuery()->fetchOne();
		return $value === false ? null : (string)$value;
	}

	/** The caller must have checked the access to the list */
	public function setDeadline(SecretSantaList $list, string $deadline): void {
		$this->listService->checkEditable($list);
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $deadline);
		if ($deadline !== '' && ($date === false || $date->format('Y-m-d') !== $deadline)) {
			throw new InvalidInputException('Invalid date.', $this->l10n->t('The date is not valid.'));
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete('secret_santa_dates')->where($qb->expr()->eq('list_id', $qb->createNamedParameter($list->getId())))->executeStatement();
		if ($deadline !== '') {
			$qb = $this->db->getQueryBuilder();
			$qb->insert('secret_santa_dates')->values(['list_id' => $qb->createNamedParameter($list->getId()), 'deadline' => $qb->createNamedParameter($deadline)])->executeStatement();
		}
	}

	/** Letters are locked from 10 days before the final date */
	private function isLocked(?string $deadline): bool {
		return $deadline !== null && date('Y-m-d') >= (new \DateTimeImmutable($deadline))->modify('-10 days')->format('Y-m-d');
	}

	public function write(string $userId, string $listId, string $kind, string $body): void {
		foreach ($this->people($this->lists->getList($listId)) as $id => $participant) {
			if ($participant->getUserId() === $userId) {
				$this->writeAs((string)$id, $listId, $kind, $body);
				return;
			}
		}
		throw new DoesNotExistException('Not a participant');
	}

	/**
	 * @throws DoesNotExistException if the user has no such role in the latest draw
	 * @throws InvalidInputException if the list is archived, the letter locked or the text invalid
	 */
	public function writeAs(string $myId, string $listId, string $kind, string $body): void {
		$body = trim($body);
		if (!in_array($kind, ['letter', 'child', 'santa'], true) || $body === '' || mb_strlen($body) > 4000) {
			throw new InvalidInputException('Invalid message.', $this->l10n->t('The text must have between 1 and 4000 characters.'));
		}
		$list = $this->lists->getList($listId);
		$this->listService->checkEditable($list);
		$draw = $this->draws->getLatestDraw($list);
		$people = $this->people($list);
		foreach ($draw === null ? [] : $this->pairings->getPairings($draw) as $p) {
			$author = $people[$kind === 'santa' ? $p->giverId : $p->receiverId] ?? null;
			$target = $people[$kind === 'santa' ? $p->receiverId : $p->giverId] ?? null;
			if ($author?->getId() !== $myId || $target === null) {
				continue;
			}
			if ($kind === 'letter') {
				if ($this->isLocked($this->getDeadline($listId))) {
					throw new InvalidInputException('Letter locked.', $this->l10n->t('Letters can no longer be changed.'));
				}
				if ($this->letter($listId, $p->receiverId) === $body) {
					return;
				}
				$qb = $this->db->getQueryBuilder();
				$qb->delete('secret_santa_msgs')->where(
					$qb->expr()->eq('list_id', $qb->createNamedParameter($listId)),
					$qb->expr()->eq('giver_id', $qb->createNamedParameter($p->receiverId)),
					$qb->expr()->eq('kind', $qb->createNamedParameter('letter')),
				)->executeStatement();
			}
			$qb = $this->db->getQueryBuilder();
			$qb->insert('secret_santa_msgs')->values(array_map(
				static fn ($value) => $qb->createNamedParameter($value),
				['list_id' => $listId, 'draw_id' => $kind === 'letter' ? 0 : $draw->getId(), 'giver_id' => $kind === 'letter' ? $p->receiverId : $p->giverId, 'kind' => $kind, 'body' => $body, 'created_at' => time()],
			))->executeStatement();
			try {
				$this->mails->sendMessageNotice($list, $this->participantService->getRecipient($target), $kind, $target->getUserId());
			} catch (\Throwable $error) {
				$this->logger->error('Could not send a Secret Santa message notification.', ['exception' => $error]);
			}
			return;
		}
		throw new DoesNotExistException('No matching draw');
	}

	private function letter(string $listId, string $authorId): ?string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('body')->from('secret_santa_msgs')->where(
			$qb->expr()->eq('list_id', $qb->createNamedParameter($listId)),
			$qb->expr()->eq('giver_id', $qb->createNamedParameter($authorId)),
			$qb->expr()->eq('kind', $qb->createNamedParameter('letter')),
		)->orderBy('id', 'DESC')->setMaxResults(1);
		$body = $qb->executeQuery()->fetchOne();
		return $body === false ? null : (string)$body;
	}

	private function people(SecretSantaList $list): array {
		$people = [];
		foreach ($this->participants->getParticipants($list) as $participant) {
			$people[$participant->getId()] = $participant;
		}
		return $people;
	}

	private function messages(string $drawId, string $giverId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('kind', 'body', 'created_at')->from('secret_santa_msgs')
			->where(
				$qb->expr()->eq('draw_id', $qb->createNamedParameter($drawId)),
				$qb->expr()->eq('giver_id', $qb->createNamedParameter($giverId)),
				$qb->expr()->neq('kind', $qb->createNamedParameter('letter')),
			)->orderBy('id');
		return $qb->executeQuery()->fetchAll();
	}
}
