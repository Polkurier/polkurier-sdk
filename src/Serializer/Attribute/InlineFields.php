<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Serializer\Attribute;

use Attribute;

/**
 * Writes this map's entries, or this object's fields, into the enclosing object instead of under
 * the field's own key.
 *
 * For payloads whose keys aren't known in advance, e.g. the answers to a contact form, whose field
 * names come from the form definition, and for a message sent with a few keys added, e.g. an order
 * priced for one carrier. An inlined object is validated at the enclosing level, so its errors
 * carry the field names as they are sent.
 *
 * An entry never replaces a key already in the payload: neither one the enclosing object writes
 * itself nor one an earlier inlined field wrote. The entry is dropped and nothing reports it,
 * drift being a matter of reading. Where the keys are declared the outcome follows from the two
 * classes; where they are data, only the caller can tell.
 *
 * Applied by {@see \Polkurier\Webservice\Serializer\InlineFieldsNormalizer}.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class InlineFields
{
}
