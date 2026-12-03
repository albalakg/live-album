<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Support\JsonSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JsonSchemaValidatorTest extends TestCase
{
    private array $schema = [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5],
            'age' => ['type' => 'integer', 'minimum' => 0],
            'kind' => ['enum' => ['a', 'b']],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 2],
            'opt' => ['type' => ['string', 'null']],
            'ref' => ['$ref' => '#/$defs/pt'],
        ],
        'required' => ['name', 'age'],
        'additionalProperties' => false,
        '$defs' => ['pt' => ['type' => 'object', 'properties' => ['x' => ['type' => 'number']], 'required' => ['x']]],
    ];

    public function test_valid_document_passes(): void
    {
        $this->assertSame([], JsonSchemaValidator::validate(['name' => 'Dan', 'age' => 3, 'kind' => 'a', 'tags' => ['x'], 'opt' => null, 'ref' => ['x' => 1.5]], $this->schema));
        $this->assertSame([], JsonSchemaValidator::validate(['name' => 'Dan', 'age' => 3.0], $this->schema), 'integral float is an integer');
    }

    #[DataProvider('invalid')]
    public function test_invalid_documents_fail(array $doc): void
    {
        $this->assertNotEmpty(JsonSchemaValidator::validate($doc, $this->schema));
    }

    public static function invalid(): array
    {
        return [
            'missing required' => [['name' => 'Dan']],
            'wrong type' => [['name' => 'Dan', 'age' => '3']],
            'too long' => [['name' => 'Danielle', 'age' => 1]],
            'bad enum' => [['name' => 'D', 'age' => 1, 'kind' => 'z']],
            'extra key' => [['name' => 'D', 'age' => 1, 'extra' => 1]],
            'too many items' => [['name' => 'D', 'age' => 1, 'tags' => ['a', 'b', 'c']]],
            'item type' => [['name' => 'D', 'age' => 1, 'tags' => [1]]],
            'below minimum' => [['name' => 'D', 'age' => -1]],
            'ref violated' => [['name' => 'D', 'age' => 1, 'ref' => []]],
        ];
    }

    public function test_empty_array_is_both_empty_object_and_empty_list(): void
    {
        $this->assertSame([], JsonSchemaValidator::validate([], ['type' => 'object', 'properties' => []]));
        $this->assertSame([], JsonSchemaValidator::validate([], ['type' => 'array', 'items' => ['type' => 'string']]));
        $this->assertNotEmpty(JsonSchemaValidator::validate(['a' => 1], ['type' => 'array']));
    }

    public function test_any_of_one_of_and_const(): void
    {
        $s = ['anyOf' => [['type' => 'string'], ['type' => 'integer']]];
        $this->assertSame([], JsonSchemaValidator::validate(3, $s));
        $this->assertNotEmpty(JsonSchemaValidator::validate(true, $s));
        $this->assertNotEmpty(JsonSchemaValidator::validate(1, ['oneOf' => [['type' => 'integer'], ['type' => 'number']]]));
        $this->assertNotEmpty(JsonSchemaValidator::validate('x', ['const' => 'y']));
    }
}
