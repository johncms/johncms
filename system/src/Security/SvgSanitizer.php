<?php

declare(strict_types=1);

namespace Johncms\Security;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Keeps the elements that draw and drops everything else, so an element nobody thought of is
 * dropped too. Animations are left out on purpose: they can rewrite a link into a script.
 */
final readonly class SvgSanitizer implements SvgSanitizerInterface
{
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
    private const string XLINK_NAMESPACE = 'http://www.w3.org/1999/xlink';

    private const array ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'style', 'image',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan',
        'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker',
        'filter', 'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feDropShadow',
        'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feMerge',
        'feMergeNode', 'feMorphology', 'feOffset',
    ];

    public function sanitize(string $svg): ?string
    {
        if (trim($svg) === '') {
            return null;
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($svg, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;
        if (! $loaded || $root === null || $root->localName !== 'svg' || $root->namespaceURI !== self::SVG_NAMESPACE) {
            return null;
        }

        $this->clean($root);
        if ($root->getElementsByTagNameNS(self::SVG_NAMESPACE, '*')->length === 0) {
            return null;
        }

        // The root alone: the document type and the processing instructions stay behind.
        $result = $document->saveXML($root);

        return $result === false ? null : $result;
    }

    private function clean(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes, false) as $attribute) {
            if (! $this->isAttributeAllowed($element, $attribute)) {
                $element->removeAttributeNode($attribute);
            }
        }

        foreach (iterator_to_array($element->childNodes, false) as $child) {
            if (! $this->isNodeAllowed($child)) {
                $element->removeChild($child);
            } elseif ($child instanceof DOMElement) {
                $this->clean($child);
            }
        }
    }

    private function isNodeAllowed(DOMNode $node): bool
    {
        if ($node instanceof DOMText) {
            return true;
        }

        return $node instanceof DOMElement
            && $node->namespaceURI === self::SVG_NAMESPACE
            && in_array($node->localName, self::ELEMENTS, true)
            && ($node->localName !== 'style' || $this->isStyleSafe($node->textContent));
    }

    private function isAttributeAllowed(DOMElement $element, DOMAttr $attribute): bool
    {
        $name = strtolower((string) $attribute->localName);

        if ($name === 'href' && in_array($attribute->namespaceURI, [null, self::XLINK_NAMESPACE], true)) {
            return $this->isLinkSafe($element, trim($attribute->value));
        }

        return $attribute->namespaceURI === null
            && ! str_starts_with($name, 'on')
            && $this->isStyleSafe($attribute->value);
    }

    /** A link leads to another part of the same drawing, or holds a raster picture itself. */
    private function isLinkSafe(DOMElement $element, string $link): bool
    {
        return str_starts_with($link, '#')
            || ($element->localName === 'image' && preg_match('#^data:image/(?:png|jpeg|webp);base64,[a-z0-9+/=\s]+$#i', $link) === 1);
    }

    /** Styles may point inside the drawing only; a backslash could spell a forbidden word. */
    private function isStyleSafe(string $style): bool
    {
        return preg_match('/\\\\|@import|image-set|src\s*\(|expression\s*\(|javascript:|url\(\s*["\']?\s*(?!["\'\s#])/i', $style) !== 1;
    }
}
