<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Core\Command\FilesMetadata;

use OC\Core\Command\FilesMetadata\Get;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\IUserFolder;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Tester\CommandTester;
use Test\TestCase;

class GetTest extends TestCase {
	private IRootFolder&MockObject $rootFolder;
	private IFilesMetadataManager&MockObject $filesMetadataManager;
	private CommandTester $command;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->filesMetadataManager = $this->createMock(IFilesMetadataManager::class);
		$this->command = new CommandTester(new Get($this->rootFolder, $this->filesMetadataManager));
	}

	private function createMetadata(): IFilesMetadata&MockObject {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->method('asArray')->willReturn(['photos-size' => ['width' => 800]]);
		return $metadata;
	}

	public function testGetWithoutUserId(): void {
		$node = $this->createMock(File::class);
		$metadata = $this->createMetadata();

		$this->rootFolder->expects($this->never())
			->method('getUserFolder');
		$this->rootFolder->expects($this->once())
			->method('getFirstNodeById')
			->with(42)
			->willReturn($node);
		$this->filesMetadataManager->expects($this->once())
			->method('getMetadataForNode')
			->with($node)
			->willReturn($metadata);

		$rc = $this->command->execute(['fileId' => '42', '--as-array' => true]);

		$this->assertSame(0, $rc);
		$this->assertStringContainsString('"width": 800', $this->command->getDisplay());
	}

	public function testGetWithUserId(): void {
		$node = $this->createMock(File::class);
		$metadata = $this->createMetadata();

		$userFolder = $this->createMock(IUserFolder::class);
		$userFolder->expects($this->once())
			->method('getFirstNodeById')
			->with(42)
			->willReturn($node);
		$this->rootFolder->expects($this->once())
			->method('getUserFolder')
			->with('alice')
			->willReturn($userFolder);
		$this->filesMetadataManager->expects($this->once())
			->method('getMetadataForNode')
			->with($node)
			->willReturn($metadata);

		$rc = $this->command->execute(['fileId' => '42', 'userId' => 'alice', '--as-array' => true]);

		$this->assertSame(0, $rc);
		$this->assertStringContainsString('"width": 800', $this->command->getDisplay());
	}

	public function testGetUnknownFileId(): void {
		$userFolder = $this->createMock(IUserFolder::class);
		$userFolder->method('getFirstNodeById')
			->with(42)
			->willReturn(null);
		$this->rootFolder->method('getUserFolder')
			->with('alice')
			->willReturn($userFolder);
		$this->filesMetadataManager->expects($this->never())
			->method('getMetadataForNode');

		$rc = $this->command->execute(['fileId' => '42', 'userId' => 'alice']);

		$this->assertSame(1, $rc);
		$this->assertStringContainsString('File with id 42 not found', $this->command->getDisplay());
	}
}
