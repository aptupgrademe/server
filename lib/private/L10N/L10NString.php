<?php

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OC\L10N;

use OCP\Server;
use Psr\Log\LoggerInterface;

class L10NString implements \JsonSerializable {
	/** @var array<string, true> */
	private static array $reported = [];

	/**
	 * @param string|string[] $text
	 */
	public function __construct(
		protected L10N $l10n,
		protected string|array $text,
		protected array $parameters,
		protected int $count = 1,
	) {
	}

	/**
	 * @return non-empty-string
	 */
	public function __toString(): string {
		$translations = $this->l10n->getTranslations();
		$identityTranslator = $this->l10n->getIdentityTranslator();

		// Use the indexed version as per \Symfony\Contracts\Translation\TranslatorInterface
		$identity = $this->text;
		if (array_key_exists($this->text, $translations)) {
			$identity = $translations[$this->text];
		}

		if (is_array($identity)) {
			$pipeCheck = implode('', $identity);
			if (str_contains($pipeCheck, '|')) {
				return 'Can not use pipe character in translations';
			}

			$identity = implode('|', $identity);
		} elseif (str_contains($identity, '|')) {
			return 'Can not use pipe character in translations';
		}

		$beforeIdentity = $identity;
		$identity = str_replace('%n', '%count%', $identity);

		$parameters = [];
		if ($beforeIdentity !== $identity) {
			$parameters = ['%count%' => $this->count];
		}

		// $count as %count% as per \Symfony\Contracts\Translation\TranslatorInterface
		$text = $identityTranslator->trans($identity, $parameters);

		try {
			$text = vsprintf($text, $this->parameters);
		} catch (\ValueError|\ArgumentCountError $e) {
			$language = $this->l10n->getLanguageCode();
			$key = $language . "\0" . $this->text;
			if (!isset(self::$reported[$key])) {
				self::$reported[$key] = true;
				Server::get(LoggerInterface::class)->warning('Invalid placeholders in translation or source string "{text}" in language "{language}"', [
					'app' => 'l10n',
					'text' => $this->text,
					'language' => $language,
					'error' => $e->getMessage(),
				]);
			}
			$text = $this->getSourceText();
		}

		if ($text === '') {
			throw new \RuntimeException('The translated text is empty: ' . $this->text);
		}

		return $text;
	}

	/**
	 * Untranslated source text (singular or plural form according to the count)
	 * with %n and the parameters applied, or unformatted if the parameters do not match.
	 */
	private function getSourceText(): string {
		$text = $this->text;
		if (preg_match('/^_(.*)_::_(.*)_$/s', $text, $matches) === 1) {
			$text = $this->count === 1 ? $matches[1] : $matches[2];
		}
		$text = str_replace('%n', (string)$this->count, $text);

		try {
			return vsprintf($text, $this->parameters);
		} catch (\ValueError|\ArgumentCountError) {
			return $text;
		}
	}

	#[\Override]
	public function jsonSerialize(): string {
		return $this->__toString();
	}
}
