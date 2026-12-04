<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Enum\Order;

/**
 * Thermal printer languages `get_label` can return instead of a PDF.
 *
 * Without a format the answer is a PDF, which is what most integrations need. Use one of these
 * only when sending straight to a label printer.
 *
 * Applies to a single order number only, and not every carrier supports every language.
 *
 * @api
 */
enum LabelFileFormatEnum: string
{
    /**
     * Zebra Programming Language at the printer's default density.
     */
    case Zpl = 'ZPL';

    /**
     * Zebra Programming Language rendered for 300 dpi printers.
     */
    case Zpl300 = 'ZPL300';

    /**
     * Datamax printer language.
     */
    case Datamax = 'DATAMAX';

    /**
     * Eltron Programming Language.
     */
    case Epl = 'EPL';
}
