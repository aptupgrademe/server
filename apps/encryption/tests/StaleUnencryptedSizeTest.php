<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\encryption\tests;

use OCA\Encryption\KeyManager;
use OCA\Files_Versions\Storage;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Server;
use Test\TestCase;
use Test\Traits\EncryptionTrait;
use Test\Traits\MountProviderTrait;
use Test\Traits\UserTrait;

/**
 * Files uploaded before `unencrypted_size` was maintained for new files still have
 * it set to 0 in the file cache. They must not be treated as empty, otherwise
 * overwriting them creates no version of the previous content.
 */
#[\PHPUnit\Framework\Attributes\Group(name: 'DB')]
class StaleUnencryptedSizeTest extends TestCase {
	use MountProviderTrait;
	use EncryptionTrait;
	use UserTrait;

	private function setUpUserFolder(): Folder {
		\OC::$server->boot();
		Server::get(KeyManager::class)->validateMasterKey();
		Server::get(KeyManager::class)->validateShareKey();
		$this->createUser('test1', 'test2');
		$this->setupForUser('test1', 'test2');
		$this->loginWithEncryption('test1');

		return Server::get(IRootFolder::class)->getUserFolder('test1');
	}

	public static function sizeProvider(): array {
		return [
			'larger than the encryption header' => [20000],
			'smaller than the encryption header' => [5000],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider(methodName: 'sizeProvider')]
	public function testOverwriteKeepsVersion(int $size): void {
		$folder = $this->setUpUserFolder();
		$name = "old-$size.bin";
		$file = $folder->newFile($name, str_repeat('a', $size));
		$file->getStorage()->getCache()->update($file->getId(), ['unencrypted_size' => 0]);

		$file = Server::get(IRootFolder::class)->getUserFolder('test1')->get($name);
		$this->assertInstanceOf(File::class, $file);
		$reportedSize = $file->getSize();

		$file->putContent('new content');

		$this->assertCount(1, Storage::getVersions('test1', '/' . $name));
		$this->assertSame($size, $reportedSize);
	}
}
