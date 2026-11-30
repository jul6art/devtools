<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Inspection\Adapter\Claude;

use Jul6Art\DevTools\Resources;
use Jul6Art\DevTools\Tracking\AtomicFileWriter;
use Jul6Art\DevTools\Xml\DomBuilder;
use Jul6Art\DevTools\Xml\SafeXmlLoader;

/**
 * What Claude saw of a stack (ADR-0057): `.devtools/discovery/<stack>.seen.xml`, versioned beside the discovery —
 * the sha256 of each file that declares one of its entry points, as of the last applied draft that looked at it.
 */
final readonly class XmlSeenFilesStore
{
    public const string XML_NAMESPACE = 'https://github.com/jul6art/devtools/schema/discovery-seen/1';

    private const int SCHEMA_VERSION = 1;

    private DomBuilder $dom;

    public function __construct(
        private AtomicFileWriter $writer = new AtomicFileWriter(),
        private SafeXmlLoader $loader = new SafeXmlLoader(),
    ) {
        $this->dom = new DomBuilder(self::XML_NAMESPACE);
    }

    /**
     * @param array<string, string> $seen path relative to the project root => sha256
     */
    public function write(string $path, string $slug, array $seen): bool
    {
        ksort($seen, \SORT_STRING);
        $xml = $this->dom->document();
        $root = $this->dom->element($xml, 'discovery-seen', ['schema-version' => (string) self::SCHEMA_VERSION, 'stack' => $slug]);

        foreach ($seen as $file => $sha256) {
            $this->dom->element($root, 'file', ['path' => $file, 'sha256' => $sha256]);
        }

        return $this->writer->write($path, $this->dom->toXml($xml));
    }

    /**
     * @return array<string, string> path => sha256; empty for a discovery written before fingerprints existed
     */
    public function read(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if (false === $content) {
            return [];
        }

        $seen = [];

        foreach ($this->dom->children(DomBuilder::root($this->loader->loadValidated($content, $path, Resources::path('schemas/discovery-seen.xsd'), self::SCHEMA_VERSION)), 'file') as $file) {
            $seen[$file->getAttribute('path')] = $file->getAttribute('sha256');
        }

        return $seen;
    }
}
