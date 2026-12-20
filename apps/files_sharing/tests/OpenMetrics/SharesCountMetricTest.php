<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_Sharing\Tests\OpenMetrics;

use OCA\Files_Sharing\OpenMetrics\SharesCountMetric;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\Group;
use Test\TestCase;

#[Group(name: 'DB')]
class SharesCountMetricTest extends TestCase {
	private const OWNER = 'shares-count-metric-test';

	private IDBConnection $connection;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->connection = Server::get(IDBConnection::class);
	}

	#[\Override]
	protected function tearDown(): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->delete('share')
			->where($qb->expr()->eq('uid_owner', $qb->createNamedParameter(self::OWNER)))
			->executeStatement();
		parent::tearDown();
	}

	private function countShares(int $shareType): int {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select($qb->func()->count('*'))
			->from('share')
			->where($qb->expr()->eq('share_type', $qb->createNamedParameter($shareType, IQueryBuilder::PARAM_INT)))
			->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	private function insertShare(int $shareType): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->insert('share')
			->values([
				'share_type' => $qb->createNamedParameter($shareType, IQueryBuilder::PARAM_INT),
				'share_with' => $qb->createNamedParameter('recipient'),
				'uid_owner' => $qb->createNamedParameter(self::OWNER),
				'uid_initiator' => $qb->createNamedParameter(self::OWNER),
				'item_type' => $qb->createNamedParameter('file'),
				'item_source' => $qb->createNamedParameter('42'),
				'file_source' => $qb->createNamedParameter(42, IQueryBuilder::PARAM_INT),
				'file_target' => $qb->createNamedParameter('/file'),
				'permissions' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'stime' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	public function testSharesByType(): void {
		$expectedUser = $this->countShares(IShare::TYPE_USER) + 2;
		$expectedLink = $this->countShares(IShare::TYPE_LINK) + 1;
		$this->insertShare(IShare::TYPE_USER);
		$this->insertShare(IShare::TYPE_USER);
		$this->insertShare(IShare::TYPE_LINK);

		$counts = [];
		foreach ((new SharesCountMetric($this->connection))->metrics() as $metric) {
			$this->assertNotEmpty($metric->labels, 'Unexpected unlabeled metric while shares exist');
			$counts[$metric->label('type')] = (int)$metric->value;
		}

		$this->assertSame($expectedUser, $counts['user'] ?? null);
		$this->assertSame($expectedLink, $counts['link'] ?? null);
	}
}
