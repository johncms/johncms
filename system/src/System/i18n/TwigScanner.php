<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

use Gettext\Translation;
use Gettext\Translations;
use Twig\Environment;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Source;

/**
 * Collects the translatable strings of Twig templates, the way PhpScanner collects them from PHP.
 *
 * It walks the parsed template rather than the compiled PHP: compilation turns a function call
 * into a lookup on an extension, and the name the string was written under is gone by then.
 *
 * Only literal arguments are collected — a call built from a variable has no string to extract,
 * which is true of the PHP scanner as well.
 */
final class TwigScanner
{
    /**
     * The arguments before the message — a domain, then a context — and whether a plural form
     * follows it. The order is that of gettext: dnpgettext(domain, context, singular, plural).
     *
     * @var array<string, array{domain: bool, context: bool, plural: bool}>
     */
    private const FUNCTIONS = [
        '__'    => ['domain' => false, 'context' => false, 'plural' => false],
        'n__'   => ['domain' => false, 'context' => false, 'plural' => true],
        'd__'   => ['domain' => true, 'context' => false, 'plural' => false],
        'dn__'  => ['domain' => true, 'context' => false, 'plural' => true],
        'p__'   => ['domain' => false, 'context' => true, 'plural' => false],
        'np__'  => ['domain' => false, 'context' => true, 'plural' => true],
        'dp__'  => ['domain' => true, 'context' => true, 'plural' => false],
        'dnp__' => ['domain' => true, 'context' => true, 'plural' => true],
    ];

    private string $defaultDomain = '';

    /**
     * @param array<string, Translations> $translations Keyed by domain.
     */
    public function __construct(
        private readonly Environment $twig,
        private readonly array $translations,
        private readonly ?Environment $mailTwig = null,
    ) {
    }

    public function setDefaultDomain(string $domain): void
    {
        $this->defaultDomain = $domain;
    }

    public function scanFile(string $file): void
    {
        $code = file_get_contents($file);
        if ($code === false) {
            return;
        }

        // A template of an email is written against the mail environment; parsing it with the
        // web one would fail on the functions only mail has.
        $twig = $this->mailTwig !== null && str_contains(str_replace(DS, '/', $file), '/templates/emails/')
            ? $this->mailTwig
            : $this->twig;

        $this->walk(
            $twig->parse($twig->tokenize(new Source($code, $file, $file))),
            $file
        );
    }

    private function walk(Node $node, string $file): void
    {
        if ($node instanceof FunctionExpression) {
            $this->collect($node, $file);
        }

        foreach ($node as $child) {
            $this->walk($child, $file);
        }

        // The blocks of an {% embed %} are a template of their own, kept beside the tree of the
        // file rather than in it.
        if ($node instanceof ModuleNode) {
            foreach ($node->getAttribute('embedded_templates') as $embedded) {
                $this->walk($embedded, $file);
            }
        }
    }

    private function collect(FunctionExpression $node, string $file): void
    {
        $name = (string) $node->getAttribute('name');
        $signature = self::FUNCTIONS[$name] ?? null;

        if ($signature === null) {
            return;
        }

        $arguments = [];
        foreach ($node->getNode('arguments') as $argument) {
            $arguments[] = $argument instanceof ConstantExpression ? $argument->getAttribute('value') : null;
        }

        $domain = $signature['domain'] ? array_shift($arguments) : $this->defaultDomain;
        $context = $signature['context'] ? array_shift($arguments) : null;
        $original = array_shift($arguments);
        $plural = $signature['plural'] ? array_shift($arguments) : null;

        if (! is_string($domain) || ! is_string($original) || $original === '') {
            return;
        }

        // A context built at runtime cannot be told apart from none, and a string filed without
        // the context it is asked for under is a string nobody can translate.
        if ($signature['context'] && (! is_string($context) || $context === '')) {
            return;
        }

        $translations = $this->translations[$domain] ?? null;
        if ($translations === null) {
            return;
        }

        $translation = $translations->find($context, $original) ?? Translation::create($context, $original);

        if (is_string($plural) && $plural !== '') {
            $translation->setPlural($plural);
        }

        $translation->getReferences()->add($file, $node->getTemplateLine());
        $translations->add($translation);
    }
}
