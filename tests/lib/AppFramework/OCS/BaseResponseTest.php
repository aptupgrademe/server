<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Test\AppFramework\OCS;

use OC\AppFramework\OCS\BaseResponse;

class ArrayValue implements \JsonSerializable {
	public function __construct(
		private array $array,
	) {
	}

	#[\Override]
	public function jsonSerialize(): mixed {
		return $this->array;
	}
}

class BaseResponseTest extends \Test\TestCase {
	public function testToXml(): void {
		/** @var BaseResponse $response */
		$response = $this->createMock(BaseResponse::class);

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent(false);
		$writer->startDocument();

		$data = [
			'hello' => 'hello',
			'information' => [
				'@test' => 'some data',
				'someElement' => 'withAttribute',
			],
			'value without key',
			'object' => new \stdClass(),
		];

		$this->invokePrivate($response, 'toXml', [$data, $writer]);
		$writer->endDocument();

		$this->assertEquals(
			"<?xml version=\"1.0\"?>\n<hello>hello</hello><information test=\"some data\"><someElement>withAttribute</someElement></information><element>value without key</element><object/>\n",
			$writer->outputMemory(true)
		);
	}

	public function testToXmlJsonSerializable(): void {
		/** @var BaseResponse $response */
		$response = $this->createMock(BaseResponse::class);

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent(false);
		$writer->startDocument();

		$data = [
			'hello' => 'hello',
			'information' => new ArrayValue([
				'@test' => 'some data',
				'someElement' => 'withAttribute',
			]),
			'value without key',
			'object' => new \stdClass(),
		];

		$this->invokePrivate($response, 'toXml', [$data, $writer]);
		$writer->endDocument();

		$this->assertEquals(
			"<?xml version=\"1.0\"?>\n<hello>hello</hello><information test=\"some data\"><someElement>withAttribute</someElement></information><element>value without key</element><object/>\n",
			$writer->outputMemory(true)
		);
	}

	public function testToXmlInvalidElementNames(): void {
		/** @var BaseResponse $response */
		$response = $this->createMock(BaseResponse::class);

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent(false);
		$writer->startDocument();

		$data = [
			'users' => [
				'1a2b' => 'leading digit',
				'a@b' => [
					'id' => 'a@b',
				],
				'a b' => null,
				'2x' => false,
				'1c' => new ArrayValue([
					'id' => '1c',
				]),
				'valid' => 'unchanged',
			],
		];

		$this->invokePrivate($response, 'toXml', [$data, $writer]);
		$writer->endDocument();
		$xml = $writer->outputMemory(true);

		$this->assertEquals(
			"<?xml version=\"1.0\"?>\n<users><element key=\"1a2b\">leading digit</element><element key=\"a@b\"><id>a@b</id></element><element key=\"a b\"/><element key=\"2x\"></element><element key=\"1c\"><id>1c</id></element><valid>unchanged</valid></users>\n",
			$xml
		);

		$parsed = simplexml_load_string($xml);
		$this->assertNotFalse($parsed);
		$keys = [];
		foreach ($parsed->element as $element) {
			$keys[] = (string)$element['key'];
		}
		$this->assertSame(['1a2b', 'a@b', 'a b', '2x', '1c'], $keys);
		$this->assertSame('unchanged', (string)$parsed->valid);
	}
}
