<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Test\User\Listeners;

use OC\User\Listeners\UserDeletedManagerCleanupListener;
use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;
use Test\Util\User\Dummy;

class UserDeletedManagerCleanupListenerTest extends TestCase {
	private IUserConfig&MockObject $userConfig;
	private IUserManager&MockObject $userManager;
	private UserDeletedManagerCleanupListener $listener;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->userConfig = $this->createMock(IUserConfig::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->listener = new UserDeletedManagerCleanupListener($this->userConfig, $this->userManager);
	}

	public function testRemovesDeletedUserFromManagerLists(): void {
		$deletedUser = $this->createMock(IUser::class);
		$deletedUser->method('getUID')->willReturn('manager');

		$this->userConfig->expects($this->once())
			->method('getValuesByUsers')
			->with('settings', 'manager', ValueType::ARRAY)
			->willReturn([
				'single' => ['manager'],
				'multiple' => ['other', 'manager'],
				'unrelated' => ['other'],
				'vanished' => ['manager'],
			]);

		$single = $this->createMock(IUser::class);
		$single->expects($this->once())->method('setManagerUids')->with([]);
		$multiple = $this->createMock(IUser::class);
		$multiple->expects($this->once())->method('setManagerUids')->with(['other']);
		$this->userManager->method('get')
			->willReturnMap([
				['single', $single],
				['multiple', $multiple],
				['vanished', null],
			]);

		$this->listener->handle(new UserDeletedEvent($deletedUser));
	}

	#[Group('DB')]
	public function testDeletingUserRemovesItAsManager(): void {
		$backend = new Dummy();
		$userManager = Server::get(IUserManager::class);
		$userManager->registerBackend($backend);
		$managedUid = $this->getUniqueID('managed_');
		$managerUid = $this->getUniqueID('manager_');
		$otherManagerUid = $this->getUniqueID('other_manager_');
		foreach ([$managedUid, $managerUid, $otherManagerUid] as $uid) {
			$backend->createUser($uid, '');
		}

		try {
			$userManager->get($managedUid)->setManagerUids([$managerUid, $otherManagerUid]);

			$userManager->get($managerUid)->delete();

			$this->assertSame([$otherManagerUid], $userManager->get($managedUid)->getManagerUids());
		} finally {
			Server::get(IUserConfig::class)->deleteUserConfig($managedUid, 'settings', 'manager');
			$userManager->removeBackend($backend);
		}
	}
}
