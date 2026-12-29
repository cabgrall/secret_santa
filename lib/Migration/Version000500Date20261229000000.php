<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Migration;

use Closure;
use OCA\SecretSanta\Db\PairingMapper;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000500Date20261229000000 extends SimpleMigrationStep {
	public function __construct(private IDBConnection $db) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('secret_santa_dates')) {
			return null;
		}
		$t = $schema->createTable('secret_santa_dates');
		$t->addColumn('list_id', Types::BIGINT, ['notnull' => true]);
		$t->addColumn('deadline', Types::STRING, ['length' => 10, 'notnull' => true]);
		$t->setPrimaryKey(['list_id'], 'ss_dates_pk');
		return $schema;
	}

	/** Letters now belong to their author (draw_id 0), so they survive a new draw */
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'draw_id', 'giver_id')->from('secret_santa_msgs')
			->where($qb->expr()->eq('kind', $qb->createNamedParameter('letter')), $qb->expr()->neq('draw_id', $qb->createNamedParameter(0)))
			->orderBy('id');
		foreach ($qb->executeQuery()->fetchAll() as $row) {
			$q = $this->db->getQueryBuilder();
			$q->select('receiver_id')->from(PairingMapper::TABLE_NAME)->where(
				$q->expr()->eq('draw_id', $q->createNamedParameter($row['draw_id'])),
				$q->expr()->eq('giver_id', $q->createNamedParameter($row['giver_id'])),
			);
			$author = $q->executeQuery()->fetchOne();
			if ($author !== false) {
				$u = $this->db->getQueryBuilder();
				$u->update('secret_santa_msgs')
					->set('giver_id', $u->createNamedParameter($author))
					->set('draw_id', $u->createNamedParameter(0))
					->where($u->expr()->eq('id', $u->createNamedParameter($row['id'])))
					->executeStatement();
			}
		}
	}
}
