<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Response;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\ParsedResponseInterface;
use Polkurier\Webservice\Serializer\Attribute\PagingField;
use Polkurier\Webservice\Serializer\ClassMemberReader;
use Polkurier\Webservice\Serializer\KeepsRawResponseTrait;
use Polkurier\Webservice\Serializer\WireNameReader;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * The paging fields every page of a list carries.
 *
 * The rows themselves, and `totalpages` where a list has it, are on the subclass, which names
 * them with the keys declared here.
 *
 * @api
 */
abstract readonly class PagedListMessage implements MessageInterface, ParsedResponseInterface
{
    use KeepsRawResponseTrait;

    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_TOTAL_ROWS = 'totalrows';
    public const string FIELD_CURRENT_PAGE = 'currentpage';
    public const string FIELD_PAGE_SIZE = 'pagesize';
    public const string FIELD_RESULT = 'result';
    /**-@#*/

    /**
     * The keys this page's paging numbers arrive under: the wire name of every property the class
     * and its parents mark with {@see PagingField}.
     *
     * A list the API sends no page count for declares no page-count property, and then there are
     * three of them rather than four.
     *
     * @return list<string>
     */
    public static function readPagingFields(): array
    {
        $fields = [];
        foreach (ClassMemberReader::readMarkedWith(static::class, PagingField::class) as $member) {
            $fields[] = WireNameReader::read($member);
        }

        return \array_values(\array_unique($fields));
    }

    /**
     * @param int $totalRows rows across all pages
     * @param int $currentPage 1-based index of this page
     * @param int $pageSize rows per page, as applied to this response
     * @param string|null $rawResponse the body of the response, as the API sent it
     */
    public function __construct(
        /**
         * @var int 0 when the API sends none
         */
        #[PagingField]
        #[Serializer\SerializedName(self::FIELD_TOTAL_ROWS)]
        public int $totalRows = 0,

        /**
         * @var int 0 when the API sends none
         */
        #[PagingField]
        #[Serializer\SerializedName(self::FIELD_CURRENT_PAGE)]
        public int $currentPage = 0,

        /**
         * @var int 0 when the API sends none
         */
        #[PagingField]
        #[Serializer\SerializedName(self::FIELD_PAGE_SIZE)]
        public int $pageSize = 0,

        #[Serializer\Ignore]
        private ?string $rawResponse = null,
    ) {}
}
