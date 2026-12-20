<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Test\OpenMetrics\Exporters;

use OC\OpenMetrics\Exporters\RunningJobs;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\OpenMetrics\IMetricFamily;
use OCP\Server;
use OCP\Snowflake\ISnowflakeGenerator;
use PHPUnit\Framework\Attributes\Group;

#[Group('DB')]
class RunningJobsTest extends ExporterTestCase {
	private const JOB_CLASS_PREFIX = 'OCA\\RunningJobsTest\\';

	#[\Override]
	protected function getExporter():IMetricFamily {
		return new RunningJobs(Server::get(IDBConnection::class));
	}

	#[\Override]
	protected function tearDown(): void {
		$connection = Server::get(IDBConnection::class);
		$qb = $connection->getQueryBuilder();
		$qb->delete('jobs')
			->where($qb->expr()->like('class', $qb->createNamedParameter(
				$connection->escapeLikeParameter(self::JOB_CLASS_PREFIX) . '%'
			)))
			->executeStatement();
		parent::tearDown();
	}

	private function insertJob(string $class, int $reservedAt): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->insert('jobs')
			->values([
				'id' => $qb->createNamedParameter(Server::get(ISnowflakeGenerator::class)->nextId()),
				'class' => $qb->createNamedParameter(self::JOB_CLASS_PREFIX . $class),
				'argument' => $qb->createNamedParameter('null'),
				'last_run' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'last_checked' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
				'reserved_at' => $qb->createNamedParameter($reservedAt, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	public function testRunningJobsByClass(): void {
		$this->insertJob('JobA', time());
		$this->insertJob('JobA', time());
		$this->insertJob('JobB', time());
		$this->insertJob('JobC', 0);

		$counts = [];
		foreach ($this->exporter->metrics() as $metric) {
			$this->assertNotEmpty($metric->labels, 'Unexpected unlabeled metric while jobs are running');
			$counts[$metric->label('class')] = (int)$metric->value;
		}

		$this->assertSame(2, $counts[self::JOB_CLASS_PREFIX . 'JobA'] ?? null);
		$this->assertSame(1, $counts[self::JOB_CLASS_PREFIX . 'JobB'] ?? null);
		$this->assertArrayNotHasKey(self::JOB_CLASS_PREFIX . 'JobC', $counts);
	}
}
