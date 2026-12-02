<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Serializer\Attribute;

use Attribute;

/**
 * One of a page's numbers about the page, rather than one of its rows.
 *
 * A list the API sends no page count for leaves its page-count property undeclared, rather than
 * declaring it unmarked.
 *
 * Applied by {@see \Polkurier\Webservice\Serializer\ResponseQuirksDenormalizer}, which drops a
 * null arriving under one of these keys so the page's own default stands, and
 * {@see \Polkurier\Webservice\Serializer\SingleRowPageDenormalizer}, which fills each with 1
 * when it reads a single record as a one-row page.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class PagingField
{
}
