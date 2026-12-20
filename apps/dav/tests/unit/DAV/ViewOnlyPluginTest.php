<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2022-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2019 ownCloud GmbH
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\DAV\Tests\unit\DAV;

use OCA\DAV\Connector\Sabre\Directory;
use OCA\DAV\Connector\Sabre\Exception\Forbidden;
use OCA\DAV\Connector\Sabre\File as DavFile;
use OCA\DAV\DAV\ViewOnlyPlugin;
use OCA\Files_Sharing\SharedStorage;
use OCA\Files_Versions\Sabre\VersionFile;
use OCA\Files_Versions\Versions\IVersion;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IUserFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use Sabre\DAV\ICollection;
use Sabre\DAV\Server;
use Sabre\DAV\Tree;
use Sabre\HTTP\RequestInterface;
use Test\TestCase;

class ViewOnlyPluginTest extends TestCase {
	private Tree&MockObject $tree;
	private RequestInterface&MockObject $request;
	private Folder&MockObject $userFolder;
	private Server&MockObject $server;
	private ViewOnlyPlugin $plugin;

	public function setUp(): void {
		parent::setUp();

		$this->userFolder = $this->createMock(IUserFolder::class);
		$this->request = $this->createMock(RequestInterface::class);
		$this->tree = $this->createMock(Tree::class);
		$this->server = $this->createMock(Server::class);

		$this->plugin = new ViewOnlyPlugin(
			$this->userFolder,
		);
		$this->server->tree = $this->tree;

		$this->plugin->initialize($this->server);
	}

	public function testCanGetNonDav(): void {
		$this->request->expects($this->once())->method('getPath')->willReturn('files/test/target');
		$this->tree->method('getNodeForPath')->willReturn(null);

		$this->assertTrue($this->plugin->checkViewOnly($this->request));
	}

	public function testCanGetNonShared(): void {
		$this->request->expects($this->once())->method('getPath')->willReturn('files/test/target');
		$davNode = $this->createMock(DavFile::class);
		$this->tree->method('getNodeForPath')->willReturn($davNode);

		$file = $this->createMock(File::class);
		$davNode->method('getNode')->willReturn($file);

		$storage = $this->createMock(IStorage::class);
		$file->method('getStorage')->willReturn($storage);
		$storage->method('instanceOfStorage')->with(ISharedStorage::class)->willReturn(false);

		$this->assertTrue($this->plugin->checkViewOnly($this->request));
	}

	public static function providesDataForCanGet(): array {
		return [
			// has attribute permissions-download enabled - can get file
			[false, true, true, true],
			// has no attribute permissions-download - can get file
			[false, null, true, true],
			// has attribute permissions-download enabled - can get file version
			[true, true, true, true],
			// has no attribute permissions-download - can get file version
			[true, null, true, true],
			// has attribute permissions-download disabled - cannot get the file
			[false, false, false, false],
			// has attribute permissions-download disabled - cannot get the file version
			[true, false, false, false],

			// Has global allowViewWithoutDownload option enabled
			// has attribute permissions-download disabled - can get file
			[false, false, false, true],
			// has attribute permissions-download disabled - can get file version
			[true, false, false, true],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider(methodName: 'providesDataForCanGet')]
	public function testCanGet(bool $isVersion, ?bool $attrEnabled, bool $expectCanDownloadFile, bool $allowViewWithoutDownload): void {
		$nodeInfo = $this->createMock(File::class);
		$nodeInfo->method('getId')->willReturn(42);
		if ($isVersion) {
			$davPath = 'versions/alice/versions/117/123456';
			$version = $this->createMock(IVersion::class);
			$version->expects($this->once())
				->method('getSourceFile')
				->willReturn($nodeInfo);
			$davNode = $this->createMock(VersionFile::class);
			$davNode->expects($this->once())
				->method('getVersion')
				->willReturn($version);

			$currentUser = $this->createMock(IUser::class);
			$currentUser->expects($this->once())
				->method('getUID')
				->willReturn('alice');
			$nodeInfo->expects($this->once())
				->method('getOwner')
				->willReturn($currentUser);

			$nodeInfo = $this->createMock(File::class);
			$owner = $this->createMock(IUser::class);
			$owner->expects($this->once())
				->method('getUID')
				->willReturn('bob');
			$this->userFolder->expects($this->once())
				->method('getFirstNodeById')
				->with(42)
				->willReturn($nodeInfo);
			$this->userFolder->expects($this->once())
				->method('getOwner')
				->willReturn($owner);
		} else {
			$davPath = 'files/path/to/file.odt';
			$davNode = $this->createMock(DavFile::class);
			$davNode->method('getNode')->willReturn($nodeInfo);
		}

		$this->request
			->expects($this->once())
			->method('getMethod')
			->willReturn('GET');

		$this->request->expects($this->once())->method('getPath')->willReturn($davPath);

		$this->tree->expects($this->once())
			->method('getNodeForPath')
			->with($davPath)
			->willReturn($davNode);

		$storage = $this->createMock(SharedStorage::class);
		$share = $this->createMock(IShare::class);
		$nodeInfo->expects($this->once())
			->method('getStorage')
			->willReturn($storage);
		$storage->method('instanceOfStorage')->with(ISharedStorage::class)->willReturn(true);
		$storage->method('getShare')->willReturn($share);

		$share->method('canDownload')->willReturn($attrEnabled ?? true);

		$share->expects($this->once())
			->method('canSeeContent')
			->willReturn($allowViewWithoutDownload && ($attrEnabled ?? true));

		if (!$expectCanDownloadFile) {
			$this->expectException(Forbidden::class);
		}
		$this->plugin->checkViewOnly($this->request);
	}

	public static function providesDataForCopyMoveWithoutDownload(): array {
		return [
			// moving the received file share itself only moves the mount point
			['MOVE', '', true, false, true],
			// moving a file inside the share to another storage
			['MOVE', 'sub/x', true, false, false],
			// copying the received file share
			['COPY', '', true, false, false],
			// moving the received file share to a non-files collection
			['MOVE', '', false, false, false],
			// moving a version of the received file share into the user's files
			['MOVE', '', true, true, false],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider(methodName: 'providesDataForCopyMoveWithoutDownload')]
	public function testCopyMoveWithoutDownload(string $method, string $internalPath, bool $destinationIsDirectory, bool $isVersion, bool $expectAllowed): void {
		$davPath = $isVersion ? 'versions/bob/versions/42/123456' : 'files/bob/shared.txt';
		$this->request->method('getMethod')->willReturn($method);
		$this->request->method('getPath')->willReturn($davPath);
		$this->server->method('getCopyAndMoveInfo')
			->with($this->request)
			->willReturn(['destination' => 'files/bob/folder/shared.txt']);

		$storage = $this->createMock(SharedStorage::class);
		$storage->method('instanceOfStorage')->with(ISharedStorage::class)->willReturn(true);
		$storage->method('getId')->willReturn('shared::/shared.txt');
		$share = $this->createMock(IShare::class);
		$share->method('canDownload')->willReturn(false);
		$storage->method('getShare')->willReturn($share);

		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($storage);
		$file->method('getInternalPath')->willReturn($internalPath);
		if ($isVersion) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('bob');
			$file->method('getOwner')->willReturn($user);
			$this->userFolder->method('getOwner')->willReturn($user);
			$version = $this->createMock(IVersion::class);
			$version->method('getSourceFile')->willReturn($file);
			$davNode = $this->createMock(VersionFile::class);
			$davNode->method('getVersion')->willReturn($version);
		} else {
			$davNode = $this->createMock(DavFile::class);
			$davNode->method('getNode')->willReturn($file);
		}

		$homeStorage = $this->createMock(IStorage::class);
		$homeStorage->method('getId')->willReturn('home::bob');
		$folder = $this->createMock(Folder::class);
		$folder->method('getStorage')->willReturn($homeStorage);
		if ($destinationIsDirectory) {
			$destinationParent = $this->createMock(Directory::class);
			$destinationParent->method('getNode')->willReturn($folder);
		} else {
			$destinationParent = $this->createMock(ICollection::class);
		}

		$this->tree->method('getNodeForPath')->willReturnMap([
			[$davPath, $davNode],
			['files/bob/folder', $destinationParent],
		]);

		if (!$expectAllowed) {
			$this->expectException(Forbidden::class);
		}
		$this->assertTrue($this->plugin->checkViewOnly($this->request));
	}
}
