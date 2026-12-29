<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace OCA\SecretSanta\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000600Date20261229120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('secret_santa_tokens')) {
			return null;
		}
		$t = $schema->createTable('secret_santa_tokens');
		$t->addColumn('participant_id', Types::BIGINT, ['notnull' => true]);
		$t->addColumn('list_id', Types::BIGINT, ['notnull' => true]);
		$t->addColumn('token', Types::STRING, ['length' => 64, 'notnull' => true]);
		$t->addColumn('email', Types::STRING, ['length' => 320, 'notnull' => true]);
		$t->setPrimaryKey(['participant_id'], 'ss_tokens_pk');
		$t->addUniqueIndex(['token'], 'ss_tokens_token');
		return $schema;
	}
}
