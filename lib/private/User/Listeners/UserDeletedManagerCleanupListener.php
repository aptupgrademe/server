<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\User\Listeners;

use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserManager;
use OCP\User\Events\UserDeletedEvent;

/**
 * Removes a deleted user from the manager list of all other users
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedManagerCleanupListener implements IEventListener {
	public function __construct(
		private IUserConfig $userConfig,
		private IUserManager $userManager,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!($event instanceof UserDeletedEvent)) {
			return;
		}

		$deletedUid = $event->getUid();
		$managersByUser = $this->userConfig->getValuesByUsers('settings', 'manager', ValueType::ARRAY);
		foreach ($managersByUser as $userId => $managerUids) {
			$remainingManagerUids = array_values(array_filter(
				$managerUids,
				static fn ($managerUid): bool => (string)$managerUid !== $deletedUid,
			));
			if (count($remainingManagerUids) === count($managerUids)) {
				continue;
			}

			// numeric user IDs become int array keys
			$this->userManager->get((string)$userId)?->setManagerUids($remainingManagerUids);
		}
	}
}
