<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Bridge\Mate;

use Jul6Art\DevTools\Ask\PageSelector;
use Jul6Art\DevTools\Mcp\ProjectQueries;
use Jul6Art\DevTools\Project\ProjectRoot;
use Symfony\AI\Mate\Attribute\MateTool;

/**
 * The answers of the MCP server, for Symfony AI Mate (ADR-0060): Mate finds this class through `extra.ai-mate`
 * and any coding agent calls it with `vendor/bin/mate tools:call`.
 *
 * It needs neither the MCP SDK nor the bundle, and nothing in DevTools names it: without Mate it is never loaded.
 */
final readonly class WorkflowTools
{
    public function __construct(private string $projectDir)
    {
    }

    /**
     * @param string|null $type   Only the workflows of this type
     * @param string|null $status Only the workflows of this freshness
     */
    #[MateTool(name: 'devtools-list-workflows', title: 'List the workflows', description: 'Lists the documented workflows of the project: identifier, type, title, freshness, confidence and page. Call it to find the identifier devtools-get-workflow needs, or to see which pages are stale.')]
    public function listWorkflows(?string $type = null, ?string $status = null): string
    {
        return self::text($this->queries()->listWorkflows($type, $status));
    }

    /**
     * @param string $id The identifier of the workflow, e.g. route.order.create
     */
    #[MateTool(name: 'devtools-get-workflow', title: 'Read a workflow', description: 'Returns the page of one workflow — what it does, what it decides, what to watch — then its files, tests, dependencies, mechanisms and history. Call it before changing a behaviour, instead of opening the documentation directory.')]
    public function getWorkflow(string $id): string
    {
        return self::text($this->queries()->getWorkflow($id));
    }

    /**
     * @param string $question The question, in plain words, in any language the pages are written in
     * @param int    $limit    At most this many pages
     */
    #[MateTool(name: 'devtools-search-workflows', title: 'Search the workflows', description: 'Returns the pages that answer a question about how the project behaves, ranked on their words, then those they lead to; the stale ones said. Read them with devtools-get-workflow and answer from them alone, citing their identifiers.')]
    public function searchWorkflows(string $question, int $limit = PageSelector::LIMIT): string
    {
        return self::text($this->queries()->searchWorkflows($question, $limit));
    }

    /**
     * @param list<string> $files   Files of the project, relative to it or absolute
     * @param bool         $changed The files modified, staged or untracked in the working tree, instead of files
     */
    #[MateTool(name: 'devtools-impact', title: 'Impact of a change', description: 'Lists the workflows a change reaches — directly, through a test, or through a dependency — and the files no workflow covers. Call it before modifying a file (--json=\'{"files": ["src/Entity/Order.php"]}\'), and before a commit with --changed.')]
    public function impact(array $files = [], bool $changed = false): string
    {
        return self::text($this->queries()->impact($files, $changed));
    }

    /**
     * @param string|null $stack A stack root (".", "front") or a knowledge key (symfony-7); every stack when omitted
     */
    #[MateTool(name: 'devtools-get-knowledge', title: 'Knowledge of the stack', description: "Returns the knowledge sheet of the project's stacks: where the framework puts its routes, rules and side effects, and the conventions the pages follow. Call it once, before reading code of a framework you are unsure of.")]
    public function getKnowledge(?string $stack = null): string
    {
        return self::text($this->queries()->knowledge($stack));
    }

    /**
     * Read on each call: Mate builds its tools to list them, in projects DevTools may know nothing about.
     */
    private function queries(): ProjectQueries
    {
        return new ProjectQueries(new ProjectRoot($this->projectDir));
    }

    /**
     * @param list<string> $blocks
     */
    private static function text(array $blocks): string
    {
        return implode("\n\n", $blocks);
    }
}
