<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Test\OpenMetrics\Exporters;

use OC\OpenMetrics\Exporters\FilesByType;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IMimeTypeLoader;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\OpenMetrics\IMetricFamily;
use OCP\Server;
use PHPUnit\Framework\Attributes\Group;

#[Group('DB')]
class FilesByTypeTest extends ExporterTestCase {
	private const MIMETYPE = 'application/x-files-by-type-test';
	private const PATH_PREFIX = 'files/FilesByTypeTest/';

	#[\Override]
	protected function getExporter():IMetricFamily {
		return new FilesByType(
			Server::get(ICacheFactory::class),
			Server::get(IDBConnection::class),
			Server::get(IMimeTypeLoader::class),
		);
	}

	#[\Override]
	protected function tearDown(): void {
		$connection = Server::get(IDBConnection::class);
		$qb = $connection->getQueryBuilder();
		$qb->delete('filecache')
			->runAcrossAllShards()
			->where($qb->expr()->like('path', $qb->createNamedParameter(
				$connection->escapeLikeParameter(self::PATH_PREFIX) . '%'
			)))
			->executeStatement();

		$qb = $connection->getQueryBuilder();
		$qb->delete('mimetypes')
			->where($qb->expr()->eq('mimetype', $qb->createNamedParameter(self::MIMETYPE)))
			->executeStatement();
		Server::get(IMimeTypeLoader::class)->reset();
		parent::tearDown();
	}

	private function insertFile(string $name, int $mimetype): void {
		$path = self::PATH_PREFIX . $name;
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->insert('filecache')
			->values([
				'storage' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'path' => $qb->createNamedParameter($path),
				'path_hash' => $qb->createNamedParameter(md5($path)),
				'mimetype' => $qb->createNamedParameter($mimetype, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	public function testFilesByMimetype(): void {
		$mimetype = Server::get(IMimeTypeLoader::class)->getId(self::MIMETYPE);
		$this->insertFile('a', $mimetype);
		$this->insertFile('b', $mimetype);

		$exporter = $this->getExporter();
		$this->assertInstanceOf(FilesByType::class, $exporter);

		$counts = [];
		foreach ($exporter->gatherMetrics() as $metric) {
			$this->assertNotEmpty($metric->labels, 'Unexpected unlabeled metric while files exist');
			$counts[$metric->label('mimetype')] = (int)$metric->value;
		}

		$this->assertSame(2, $counts[self::MIMETYPE] ?? null);
	}
}
