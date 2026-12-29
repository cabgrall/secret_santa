<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000400Date20261228000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('secret_santa_msgs')) {
			return null;
		}
		$t = $schema->createTable('secret_santa_msgs');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		foreach (['list_id', 'draw_id', 'giver_id'] as $c) {
			$t->addColumn($c, Types::BIGINT, ['notnull' => true]);
		}
		$t->addColumn('kind', Types::STRING, ['length' => 8, 'notnull' => true]);
		$t->addColumn('body', Types::TEXT, ['notnull' => true]);
		$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$t->setPrimaryKey(['id'], 'ss_msgs_pk');
		$t->addIndex(['draw_id', 'giver_id'], 'ss_msgs_pair');
		$t->addIndex(['list_id'], 'ss_msgs_list');
		return $schema;
	}
}
