<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Tests\Bridge\Mate;

use Jul6Art\DevTools\Bridge\Mate\WorkflowTools;
use Jul6Art\DevTools\Clock\FrozenClock;
use Jul6Art\DevTools\Inspection\Adapter\Symfony\SymfonyAdapter;
use Jul6Art\DevTools\Inspection\AdapterResolver;
use Jul6Art\DevTools\Inspection\InspectionOptions;
use Jul6Art\DevTools\Inspection\InspectionPipeline;
use Jul6Art\DevTools\Mcp\McpServer;
use Jul6Art\DevTools\Mcp\ProjectQueries;
use Jul6Art\DevTools\Mcp\ToolRefused;
use Jul6Art\DevTools\Project\ProjectRoot;
use Jul6Art\DevTools\Tests\Inspection\Adapter\Symfony\RecordedConsoleRunner;
use Jul6Art\DevTools\Tests\Support\CopiesFixtureProjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * ADR-0060: Mate gives the answers of the MCP server, from the container it builds itself.
 */
#[CoversClass(WorkflowTools::class)]
final class WorkflowToolsTest extends TestCase
{
    use CopiesFixtureProjects;

    private const string BRIDGE = __DIR__.'/../../../src/Bridge/Mate';

    public function testItAnswersAsTheMcpServerDoes(): void
    {
        $project = $this->copyFixtureProject('symfony-minimal');
        new InspectionPipeline(new AdapterResolver([new SymfonyAdapter(new RecordedConsoleRunner())]), new FrozenClock(new \DateTimeImmutable('2026-12-22T15:00:00+01:00')))->run(new InspectionOptions($project, noAi: true));
        $queries = new ProjectQueries(new ProjectRoot($project));
        $tools = self::tools($project);

        $list = $tools->listWorkflows();
        self::assertSame(implode("\n\n", $queries->listWorkflows()), $list);
        self::assertSame(1, preg_match('/"id":"(route\.[^"]+)"/', $list, $found));
        self::assertSame(implode("\n\n", $queries->getWorkflow($found[1])), $tools->getWorkflow($found[1]));
        self::assertSame(implode("\n\n", $queries->searchWorkflows('order')), $tools->searchWorkflows('order'));
        self::assertSame(implode("\n\n", $queries->impact(['src/Controller/OrderController.php'])), $tools->impact(['src/Controller/OrderController.php']));
        self::assertSame(implode("\n\n", $queries->knowledge()), $tools->getKnowledge());
    }

    public function testAProjectNeverInspectedGetsTheCommandToRun(): void
    {
        $tools = self::tools($this->copyFixtureProject('symfony-minimal'));

        $this->expectException(ToolRefused::class);
        $this->expectExceptionMessageIsOrContains('workflows:inspect');
        $tools->listWorkflows();
    }

    public function testMateFindsEveryToolOfTheMcpServer(): void
    {
        $names = [];
        foreach (new \ReflectionClass(WorkflowTools::class)->getMethods() as $method) {
            foreach ($method->getAttributes(MateTool::class) as $attribute) {
                $names[] = str_replace('-', '_', substr((string) $attribute->newInstance()->name, \strlen('devtools-')));
            }
        }

        preg_match_all("/^ {16}'([a-z_]+)',$/m", (string) file_get_contents((string) new \ReflectionClass(McpServer::class)->getFileName()), $served);
        self::assertSame($served[1], $names);

        $composer = json_decode((string) file_get_contents(__DIR__.'/../../../composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['extra']);
        self::assertSame(['scan-dirs' => ['src/Bridge/Mate'], 'includes' => ['src/Bridge/Mate/config.php'], 'instructions' => 'src/Bridge/Mate/INSTRUCTIONS.md'], $composer['extra']['ai-mate'] ?? null);
        self::assertFileExists(self::BRIDGE.'/INSTRUCTIONS.md');
    }

    private static function tools(string $project): WorkflowTools
    {
        $container = new ContainerBuilder();
        $container->setParameter('mate.root_dir', $project);
        new PhpFileLoader($container, new FileLocator(self::BRIDGE))->load('config.php');
        $container->getDefinition(WorkflowTools::class)->setPublic(true);
        $container->compile(true);
        $tools = $container->get(WorkflowTools::class);
        self::assertInstanceOf(WorkflowTools::class, $tools);

        return $tools;
    }
}
