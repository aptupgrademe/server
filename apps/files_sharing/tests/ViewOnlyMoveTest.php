<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_Sharing\Tests;

use OC\Files\Filesystem;
use OC\Files\Storage\Temporary;
use OC\Files\View;
use OCA\DAV\Connector\Sabre\Directory;
use OCA\DAV\Connector\Sabre\Exception\Forbidden;
use OCA\DAV\Connector\Sabre\ObjectTree;
use OCA\DAV\DAV\ViewOnlyPlugin;
use OCP\Constants;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Storage\ISharedStorage;
use OCP\Server;
use OCP\Share\IShare;
use Sabre\DAV\Server as DavServer;
use Sabre\HTTP\Request;

/**
 * Moving shares without download permission through the DAV ViewOnlyPlugin
 */
#[\PHPUnit\Framework\Attributes\Group(name: 'DB')]
class ViewOnlyMoveTest extends TestCase {
	private ObjectTree $tree;
	private ViewOnlyPlugin $plugin;

	protected function setUp(): void {
		parent::setUp();

		$this->view->file_put_contents('secret.txt', 'secret');
		$this->view->mkdir('viewonly');
		$this->view->file_put_contents('viewonly/inner.txt', 'inner');
		$this->shareWithoutDownload('secret.txt', Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_SHARE);
		$this->shareWithoutDownload('viewonly', Constants::PERMISSION_ALL);

		$this->loginHelper(self::TEST_FILES_SHARING_API_USER3);
		(new View('/' . self::TEST_FILES_SHARING_API_USER3 . '/files'))->mkdir('received');
		$this->share(IShare::TYPE_USER, 'received', self::TEST_FILES_SHARING_API_USER3, self::TEST_FILES_SHARING_API_USER2, Constants::PERMISSION_ALL);

		$this->loginHelper(self::TEST_FILES_SHARING_API_USER2);
		$this->view2->mkdir('target');
		$this->view2->mkdir('outgoing');
		$this->share(IShare::TYPE_USER, 'outgoing', self::TEST_FILES_SHARING_API_USER2, self::TEST_FILES_SHARING_API_USER3, Constants::PERMISSION_ALL);
		Filesystem::mount(new Temporary([]), [], '/' . self::TEST_FILES_SHARING_API_USER2 . '/files/external');

		$root = new Directory($this->view2, $this->view2->getFileInfo(''));
		$this->tree = new ObjectTree();
		$this->tree->init($root, $this->view2, Server::get(IMountManager::class));
		$server = new DavServer($this->tree);
		$server->setBaseUri('/');
		$this->plugin = new ViewOnlyPlugin($this->rootFolder->getUserFolder(self::TEST_FILES_SHARING_API_USER2));
		$this->plugin->initialize($server);
	}

	private function shareWithoutDownload(string $path, int $permissions): void {
		$share = $this->share(IShare::TYPE_USER, $path, self::TEST_FILES_SHARING_API_USER1, self::TEST_FILES_SHARING_API_USER2, $permissions);
		$attributes = $share->newAttributes();
		$attributes->setAttribute('permissions', 'download', false);
		$share->setAttributes($attributes);
		$this->shareManager->updateShare($share);
	}

	private function davRequest(string $method, string $source, string $destination): void {
		$request = new Request($method, '/' . $source, ['Destination' => '/' . $destination]);
		$request->setBaseUrl('/');
		$this->plugin->checkViewOnly($request);
		if ($method === 'MOVE') {
			$this->tree->move($source, $destination);
		} else {
			$this->tree->copy($source, $destination);
		}
	}

	public static function providesAllowedMoves(): array {
		return [
			'into own folder' => ['target/secret.txt'],
			'rename' => ['renamed.txt'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider(methodName: 'providesAllowedMoves')]
	public function testMoveShareRoot(string $destination): void {
		$this->davRequest('MOVE', 'secret.txt', $destination);

		$info = $this->view2->getFileInfo($destination);
		$this->assertTrue($info->getStorage()->instanceOfStorage(ISharedStorage::class));
		$this->assertSame('', $info->getInternalPath());
		$this->assertFalse($this->view2->file_exists('secret.txt'));
		$this->assertSame('secret', $this->view->file_get_contents('secret.txt'));
	}

	public static function providesForbiddenMoves(): array {
		return [
			'into outgoing share' => ['secret.txt', 'outgoing/secret.txt'],
			'into received share' => ['secret.txt', 'received/secret.txt'],
			'into other storage' => ['secret.txt', 'external/secret.txt'],
			'file out of view-only folder share' => ['viewonly/inner.txt', 'target/inner.txt'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider(methodName: 'providesForbiddenMoves')]
	public function testMoveForbidden(string $source, string $destination): void {
		try {
			$this->davRequest('MOVE', $source, $destination);
			$this->fail('Expected Forbidden');
		} catch (Forbidden) {
		}

		$this->assertTrue($this->view2->file_exists($source));
		$this->assertFalse($this->view2->file_exists($destination));
	}

	public function testCopyShareRootForbidden(): void {
		$this->expectException(Forbidden::class);
		$this->davRequest('COPY', 'secret.txt', 'target/secret.txt');
	}
}
