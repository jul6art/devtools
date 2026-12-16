<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Inspection;

use Jul6Art\DevTools\Ai\GroupBrief;
use Jul6Art\DevTools\Ai\PageBrief;
use Jul6Art\DevTools\Ai\PageDraft;
use Jul6Art\DevTools\Ai\XmlGroupBriefStore;
use Jul6Art\DevTools\Ai\XmlPageBriefStore;
use Jul6Art\DevTools\Ask\SearchIndexStore;
use Jul6Art\DevTools\Clock\Clock;
use Jul6Art\DevTools\Clock\SystemClock;
use Jul6Art\DevTools\Config\Config;
use Jul6Art\DevTools\Config\InvalidConfig;
use Jul6Art\DevTools\Config\XmlConfigReader;
use Jul6Art\DevTools\Console\MemoryLimit;
use Jul6Art\DevTools\Glossary\Glossary;
use Jul6Art\DevTools\Glossary\GlossaryBriefWriter;
use Jul6Art\DevTools\Glossary\GlossaryCollector;
use Jul6Art\DevTools\Glossary\GlossaryRenderer;
use Jul6Art\DevTools\Glossary\TermStatus;
use Jul6Art\DevTools\Glossary\XmlGlossaryStore;
use Jul6Art\DevTools\Inspection\Adapter\AdapterInterface;
use Jul6Art\DevTools\Inspection\Adapter\Claude\Discovery;
use Jul6Art\DevTools\Inspection\Adapter\Claude\DiscoveryBrief;
use Jul6Art\DevTools\Inspection\Adapter\Claude\XmlDiscoveryBriefStore;
use Jul6Art\DevTools\Inspection\Diff\WorkflowChange;
use Jul6Art\DevTools\Inspection\Diff\WorkflowDiffer;
use Jul6Art\DevTools\Inspection\Freshness\DecisionKind;
use Jul6Art\DevTools\Inspection\Freshness\FileHasher;
use Jul6Art\DevTools\Inspection\Freshness\FreshnessDecision;
use Jul6Art\DevTools\Inspection\Freshness\FreshnessResolver;
use Jul6Art\DevTools\Inspection\Freshness\GitClient;
use Jul6Art\DevTools\Inspection\Freshness\GitState;
use Jul6Art\DevTools\Inspection\Freshness\ReasonKind;
use Jul6Art\DevTools\Inspection\Graph\PhpReferenceExtractor;
use Jul6Art\DevTools\Inspection\Graph\WorkflowBuilder;
use Jul6Art\DevTools\Inspection\Model\FileRef;
use Jul6Art\DevTools\Inspection\Model\InspectionResult;
use Jul6Art\DevTools\Inspection\Model\InvalidModel;
use Jul6Art\DevTools\Inspection\Model\Serialization\ModelXmlSerializer;
use Jul6Art\DevTools\Inspection\Model\Workflow;
use Jul6Art\DevTools\Inspection\Model\WorkflowGroup;
use Jul6Art\DevTools\Inspection\Model\WorkflowId;
use Jul6Art\DevTools\Inspection\Model\WorkflowIdCollision;
use Jul6Art\DevTools\Inspection\Model\WorkflowType;
use Jul6Art\DevTools\Inspection\Model\WorkflowTypeRegistry;
use Jul6Art\DevTools\Inspection\Progress\NullProgressReporter;
use Jul6Art\DevTools\Inspection\Progress\ProgressReporter;
use Jul6Art\DevTools\Link\LinkCheck;
use Jul6Art\DevTools\Link\XmlLinksStore;
use Jul6Art\DevTools\Project\ProjectLock;
use Jul6Art\DevTools\Project\ProjectRoot;
use Jul6Art\DevTools\Rendering\GraphRenderer;
use Jul6Art\DevTools\Rendering\GroupPageRenderer;
use Jul6Art\DevTools\Rendering\GroupPageSection;
use Jul6Art\DevTools\Rendering\MarkdownWriter;
use Jul6Art\DevTools\Rendering\MenuRenderer;
use Jul6Art\DevTools\Rendering\PageParser;
use Jul6Art\DevTools\Rendering\PageRenderer;
use Jul6Art\DevTools\Rendering\PageSection;
use Jul6Art\DevTools\Rendering\ParsedPage;
use Jul6Art\DevTools\Rendering\RenderingContext;
use Jul6Art\DevTools\Resources;
use Jul6Art\DevTools\Scenario\ScenarioReview;
use Jul6Art\DevTools\Scenario\XmlScenarioIndexStore;
use Jul6Art\DevTools\Stack\Knowledge\KnowledgeBrief;
use Jul6Art\DevTools\Stack\Knowledge\KnowledgeCanvas;
use Jul6Art\DevTools\Stack\Knowledge\KnowledgeLibrary;
use Jul6Art\DevTools\Stack\Knowledge\KnowledgeProvider;
use Jul6Art\DevTools\Stack\Knowledge\XmlKnowledgeBriefStore;
use Jul6Art\DevTools\Stack\StackDetectionFailed;
use Jul6Art\DevTools\Stack\StackDetector;
use Jul6Art\DevTools\Stack\StackDocument;
use Jul6Art\DevTools\Stack\StackProfile;
use Jul6Art\DevTools\Stack\XmlStackStore;
use Jul6Art\DevTools\Tracking\AtomicFileWriter;
use Jul6Art\DevTools\Tracking\DevToolsDirectory;
use Jul6Art\DevTools\Tracking\FilesToWorkflows;
use Jul6Art\DevTools\Tracking\Generation;
use Jul6Art\DevTools\Tracking\GenerationMode;
use Jul6Art\DevTools\Tracking\Index;
use Jul6Art\DevTools\Tracking\Initializer;
use Jul6Art\DevTools\Tracking\Rename\RenameDetector;
use Jul6Art\DevTools\Tracking\Rename\WorkflowRenamer;
use Jul6Art\DevTools\Tracking\Revision;
use Jul6Art\DevTools\Tracking\TrackedFile;
use Jul6Art\DevTools\Tracking\TrackingDocument;
use Jul6Art\DevTools\Tracking\TrackingStatus;
use Jul6Art\DevTools\Tracking\VcsState;
use Jul6Art\DevTools\Tracking\XmlFilesToWorkflowsStore;
use Jul6Art\DevTools\Tracking\XmlIndexStore;
use Jul6Art\DevTools\Tracking\XmlTrackingStore;
use Jul6Art\DevTools\Version;
use Jul6Art\DevTools\Xml\InvalidXml;
use Symfony\Component\Filesystem\Filesystem;

/**
 * `workflows:inspect` from end to end (specs § 4.3, ADR-0009): stack, entry points, graph, pages, tracking
 * files, index, menu, report.
 *
 * A workflow is rewritten only when freshness says so (ADR-0010): a re-run on an unchanged project
 * modifies no file outside `reports/`.
 */
final readonly class InspectionPipeline
{
    public function __construct(
        private AdapterResolver $adapters = new AdapterResolver(),
        private Clock $clock = new SystemClock(),
        private AtomicFileWriter $writer = new AtomicFileWriter(),
        private GitClient $git = new GitClient(),
        private FileHasher $hasher = new FileHasher(),
        private WorkflowDiffer $differ = new WorkflowDiffer(),
    ) {
    }

    public function run(InspectionOptions $options, ProgressReporter $progress = new NullProgressReporter()): InspectionReport
    {
        // Every command that analyses the code comes through here: none keeps the machine's 128 MB.
        MemoryLimit::raiseTo();

        $report = new InspectionReport($this->clock->now());
        $started = microtime(true);
        $lock = null;

        try {
            $directory = new DevToolsDirectory(new ProjectRoot($options->path), $options->docs);

            if (!$options->dryRun) {
                new Initializer($this->writer)->initialize($directory);
                $lock = ProjectLock::acquire($directory->path());
            }

            $this->inspect($directory, $options, $report, $progress);
        } catch (InvalidXml|InvalidConfig|InvalidModel|WorkflowIdCollision|StackDetectionFailed|\InvalidArgumentException|\RuntimeException $error) {
            $report->errors[] = $error->getMessage();
        } finally {
            $progress->finish();
            $lock?->release();
        }

        $report->seconds = microtime(true) - $started;
        $report->filesHashed = $this->hasher->hashes();
        $report->gitProcesses = $this->git->processes();
        $report->peakMemoryBytes = memory_get_peak_usage(true);

        if (!$options->dryRun && isset($directory) && is_dir($directory->path())) {
            $report->path = $directory->path('reports/inspect-'.$report->startedAt->format('Y-m-d-His').'.md');
            $this->writer->write($report->path, $report->toMarkdown());
        }

        return $report;
    }

    private function inspect(DevToolsDirectory $directory, InspectionOptions $options, InspectionReport $report, ProgressReporter $progress): void
    {
        $progress->stage('Configuration and stack');
        $config = new XmlConfigReader()->read($directory->configFile());
        $types = new WorkflowTypeRegistry($config->customTypes);

        if (null !== $options->only) {
            $types->get($options->only);
        }

        $stackStore = new XmlStackStore($this->writer);
        $previousStacks = is_file($directory->stackFile()) ? $stackStore->read($directory->stackFile()) : null;
        $stacks = new StackDetector()->detect($directory->root, $config, $previousStacks);

        // ADR-0030: a stack Claude documented that a native adapter now reads switches only when asked to.
        [$stacks, $switches] = new AdapterSwitch($this->adapters)->apply($directory, $stacks, $previousStacks, $config, $options->switchAdapter, $options->dryRun);
        $report->warnings = [...$report->warnings, ...$switches];
        $report->projectName = $stacks->projectName;

        if (!$options->dryRun) {
            $stackStore->write($directory->stackFile(), $stacks);
        }

        [$workflows, $uncovered, $stackOf, $discoveries] = $this->workflowsOf($directory->root, $stacks, $config, $report, $progress);

        if ([] !== $report->errors) {
            return;
        }

        $progress->stage('Freshness');
        $now = $this->clock->now();
        $this->hasher->reset();
        $tracking = new XmlTrackingStore($types, $this->writer);
        $previous = $this->previousTracking($directory, $tracking);

        // ADR-0036: a workflow gone and a new one sharing most of their files are probably one, renamed.
        foreach (new RenameDetector()->detect($previous, $workflows) as [$old, $new, $share]) {
            if ($options->applyRenames && !$options->dryRun) {
                new WorkflowRenamer($this->clock, $this->writer, $this->git)->rename($directory, $types, new WorkflowId($old), new WorkflowId($new));
                $report->warnings[] = \sprintf('%s renamed %s: its page, its history and every reference followed.', $old, $new);
            } else {
                $report->warnings[] = \sprintf('Probably a rename, %s → %s (%d %% of their files shared): devtools workflows:rename %1$s %2$s keeps its page and history — or inspect with --apply-renames.', $old, $new, (int) round($share * 100));
            }
        }

        if ($options->applyRenames) {
            $previous = $this->previousTracking($directory, $tracking);
        }

        [$vcs, $candidates] = $this->changes($directory->root, $previous, $options, $directory->docs);
        $report->decisions = new FreshnessResolver($this->hasher)->resolve($directory->root, $workflows, $previous, $candidates, $options->force, $options->forceAll);
        $decisions = $report->decisions;

        foreach (array_diff($options->force, array_map(static fn (Workflow $workflow): string => $workflow->id->value, $workflows)) as $unknown) {
            $report->warnings[] = \sprintf('--force=%s names no workflow of this project; nothing was forced for it.', $unknown);
        }
        $links = new XmlLinksStore()->read($directory->path(XmlLinksStore::FILE));
        $context = RenderingContext::of($workflows)->withLinks($links, $directory->docs);
        $documents = [];
        $written = static fn (Workflow|TrackingDocument $workflow): bool => !$options->dryRun && (null === $options->only || $options->only === $workflow->type->name);
        // The group pages a moved page left: type and directory => README.
        $vacated = [];

        $progress->stage('Rendering pages', \count($workflows));

        foreach ($workflows as $workflow) {
            $progress->advance($workflow->id->value);
            $old = $previous[$workflow->id->value] ?? null;
            $decision = $decisions[$workflow->id->value];
            // ⚠️ A page that changes directory has changed, whatever the freshness says of its code: the
            // grouping of ADR-0045 moved it, and leaving it out would keep the old file for ever — the
            // index points at the new one, so nothing would ever delete it.
            $moved = $old instanceof TrackingDocument && $old->group?->directory !== $workflow->group?->directory;

            $report->entryFiles[$workflow->id->value] = $workflow->main->declaredIn->path;

            if ($old instanceof TrackingDocument && GenerationMode::NoAi === $old->generated->mode) {
                $report->neverWritten[] = $workflow->id->value;
            }

            // ADR-0046: the two versions are in hand here and nowhere else — comparing them anywhere else
            // would mean parsing the code or reading the tracking files a second time.
            if ($old instanceof TrackingDocument) {
                $changes = $this->differ->between($old, $workflow);

                if ([] !== $changes) {
                    $report->changes[$workflow->id->value] = $changes;

                    if (null !== $old->vcs->commit) {
                        $report->writtenFrom[$workflow->id->value] = $old->vcs->commit;
                    }
                }
            }

            // ⚠️ ADR-0047: accepting one fact must not rewrite the page of a workflow nobody accepted.
            // Its tracking file keeps the old state, so it stays in drift until someone decides on it.
            if ([] !== $options->restrictTo && !\in_array($workflow->id->value, $options->restrictTo, true)) {
                if ($old instanceof TrackingDocument) {
                    $documents[] = $old;
                    $report->record($workflow->type->name, 'unchanged');
                }

                continue;
            }

            if (DecisionKind::Keep === $decision->kind && !$moved && $old instanceof TrackingDocument) {
                $documents[] = $old;
                $report->record($workflow->type->name, 'unchanged');

                if ($written($workflow)) {
                    $this->migrateTemplate($directory, $workflow, $old, $context, $report);
                }

                continue;
            }

            $history = match (true) {
                DecisionKind::Create === $decision->kind => [new Revision($now, $vcs->commit, 'initial')],
                DecisionKind::ManualStale === $decision->kind => $old->history ?? [],
                DecisionKind::Keep === $decision->kind => [...($old->history ?? []), new Revision($now, $vcs->commit, 'grouping: the page moved to another directory')],
                default => [...($old->history ?? []), new Revision($now, $vcs->commit, self::why($decision, $report->changes[$workflow->id->value] ?? []))],
            };
            $document = $this->trackingOf($directory->root, $workflow, $old, $now, $vcs, $history);
            $documents[] = $document;

            if (DecisionKind::ManualStale === $decision->kind) {
                $report->warnings[] = \sprintf('%s is marked manual and its code changed (%s): its page was not rewritten.', $workflow->id, $decision->describe());
                $report->record($workflow->type->name, 'unchanged');

                if ($written($workflow)) {
                    $tracking->write($directory->trackingFile($workflow->type, $workflow->id), $document);
                }

                continue;
            }

            $report->record($workflow->type->name, DecisionKind::Create === $decision->kind ? 'created' : 'updated');

            if ($written($workflow)) {
                $pageFile = $directory->pageFile($workflow->type, $workflow->id, $workflow->group?->directory);

                // The page moved: what Claude wrote is read from where it was, and the old file goes.
                $from = $moved && $old instanceof TrackingDocument ? $directory->pageFile($workflow->type, $workflow->id, $old->group?->directory) : $pageFile;
                $page = new PageRenderer()->render($workflow, $document->history, $context, self::writtenPage($from));

                if ($from !== $pageFile) {
                    new Filesystem()->remove([$from]);

                    // ⚠️ …and the group it left may list nothing that is still there: a README whose every
                    // link is dead. Found on an application whose sign-in routes moved to a bundle's
                    // controller: `security/README.md` outlived its pages, `--prune` included — a move is not
                    // an orphan, so the pruning never saw it.
                    if ($old instanceof TrackingDocument && $old->group instanceof WorkflowGroup) {
                        $vacated[$old->type->name."\0".$old->group->directory] = $directory->groupPageFile($old->type, $old->group->directory);
                    }
                }

                if ($this->writer->write($pageFile, $page)) {
                    ++$report->pagesWritten;
                    $report->bytesWritten += \strlen($page);
                }

                $tracking->write($directory->trackingFile($workflow->type, $workflow->id), $document);
            }
        }

        // An entry point that disappeared: its page is kept and flagged; only --prune deletes it.
        $orphans = [];
        // ⚠️ Pruned workflows are kept apart, and still handed to the group pages: a controller whose
        // last route was deleted leaves a README listing nothing. `continue` alone dropped them, and
        // the directory survived every prune.
        $pruned = [];

        foreach ($previous as $id => $old) {
            if (isset($decisions[$id]) && DecisionKind::Orphan !== $decisions[$id]->kind) {
                continue;
            }

            $report->record($old->type->name, 'orphaned');

            // --only names the type being written: --prune must not delete the pages of the others.
            if ($options->prune && (null === $options->only || $options->only === $old->type->name)) {
                if (!$options->dryRun) {
                    new Filesystem()->remove([$directory->pageFile($old->type, $old->id, $old->group?->directory), $directory->trackingFile($old->type, $old->id)]);
                }

                $pruned[] = $old;

                continue;
            }

            $orphans[] = $orphan = TrackingStatus::Orphaned === $old->status ? $old : new TrackingDocument($old->id, $old->type, $old->title, $old->generated, $old->vcs, $old->main, $old->satellites, $old->files, $old->tests, $old->packages, $old->dependsOn, $old->confidence, $old->producer, TrackingStatus::Orphaned, $old->history, $old->decisions, $old->mechanisms, $old->group);

            if ($written($orphan)) {
                $tracking->write($directory->trackingFile($orphan->type, $orphan->id), $orphan);
            }
        }

        if (!$options->dryRun) {
            $this->writeGroupPages($directory, $workflows, $orphans, $pruned, $vacated, $options, $report);
        }

        $progress->finish();

        // ADR-0038: what links.xml says that the code no longer holds — the links themselves are
        // computed by --link only, which reads the neighbours, and after which these would be stale.
        $report->linkProblems = $options->link ? [] : new LinkCheck()->problems($directory, $links, array_map(static fn (Workflow $workflow): string => $workflow->id->value, $workflows));

        foreach ($report->linkProblems as $problem) {
            $report->warnings[] = 'Linked projects: '.$problem.'.';
        }

        if ($options->dryRun) {
            return;
        }

        $progress->stage('Knowledge and briefs');
        $knowledge = $this->knowledge($directory, $stacks, $config, $options, $report);

        if (!$options->noAi) {
            $this->writeDiscoveryBriefs($directory, $config, $discoveries, $knowledge, $report);
        }
        $glossary = $this->glossary($directory, $config, $workflows, $knowledge, $options, $report);

        if (!$options->noAi) {
            $this->writeBriefs($directory, $config, $knowledge, $stackOf, $workflows, $decisions, $documents, $types, $options, $report, $glossary);
        }

        $progress->stage('Index, menu and graph');
        $indexStore = new XmlIndexStore($types, $this->writer);
        $index = Index::fromTracking($now, $vcs, [...$documents, ...$orphans], $directory->docs);

        // The index keeps its date and commit while its entries do not change. Recording HEAD instead would
        // make committing the documentation change the documentation, forever.
        if (is_file($directory->indexFile())) {
            $previousIndex = $indexStore->read($directory->indexFile());
            $unchanged = new Index($previousIndex->scannedAt, $previousIndex->vcs, $index->entries, $directory->docs, $index->groups);

            if ($indexStore->serialize($unchanged) === $indexStore->serialize($previousIndex)) {
                $index = $previousIndex;
            }
        }

        $indexStore->write($directory->indexFile(), $index);
        new XmlFilesToWorkflowsStore($this->writer)->write($directory->filesToWorkflowsFile(), FilesToWorkflows::fromTracking($documents));
        $scenarios = ScenarioReview::attention(new XmlScenarioIndexStore()->read($directory->scenarioIndexFile()), $index);

        foreach (ScenarioReview::orphans($scenarios) as $scenario => $reason) {
            $report->warnings[] = \sprintf('The scenario %s is %s.', $scenario, $reason);
        }

        $this->writer->write($directory->menuFile(), new MenuRenderer()->render($stacks, $index, $uncovered, $config->customTypes, $directory->docs, $scenarios, is_file($directory->root->absolute($directory->docs.'/glossary.md')), $links));
        $this->writer->write($directory->overviewFile(), new GraphRenderer()->render($workflows));

        // ADR-0039: what a question is answered from, once the pages are written.
        new SearchIndexStore($this->writer)->write($directory, $types);
    }

    /**
     * The version-control state, and the files git reports as changed since the documentation was written
     * — or null when every file must be hashed: no git, no previous commit found (a rebase, a copy), or
     * `--since`. At most four git processes, whatever the size of the project.
     *
     * @param array<string, TrackingDocument> $previous
     *
     * @return array{VcsState, list<string>|null}
     */
    private function changes(ProjectRoot $root, array $previous, InspectionOptions $options, string $docs): array
    {
        $state = $this->git->state($root);

        if (!$state instanceof GitState) {
            return [VcsState::none(), null];
        }

        $workingTree = $this->git->workingTree($root, $state, [DevToolsDirectory::NAME, $docs]);
        $vcs = new VcsState($state->commit, $state->branch, [] !== $workingTree);
        $recorded = array_values(array_unique(array_filter(array_map(static fn (TrackingDocument $document): ?string => $document->vcs->commit, $previous))));

        if (null !== $options->since || [] === $recorded) {
            return [$vcs, null];
        }

        // The oldest recorded commit covers every newer one: one diff for all workflows.
        $base = $this->oldest($root, $recorded);

        if (null === $base) {
            return [$vcs, null];
        }

        return [$vcs, array_values(array_unique([...$this->git->changedSince($root, $base), ...$workingTree]))];
    }

    /**
     * @param non-empty-list<string> $commits
     */
    private function oldest(ProjectRoot $root, array $commits): ?string
    {
        // Workflows are rewritten together, so documents almost always share one commit; when they do not,
        // the first recorded one is checked, and a missing commit means hashing everything.
        sort($commits, \SORT_STRING);
        $commit = $commits[0];

        return 1 === \count($commits) && $this->git->commitExists($root, $commit) ? $commit : null;
    }

    /**
     * Why a page is rewritten, in the words of ADR-0046 when a fact moved: « modified decision
     * App\Entity\User::email » says more than « files changed: src/Entity/User.php », which names a file
     * holding twenty other things.
     *
     * @param list<WorkflowChange> $changes
     */
    private static function why(FreshnessDecision $decision, array $changes): string
    {
        if ([] === $changes) {
            return $decision->describe();
        }

        $first = self::describe($changes[0]);

        return 1 === \count($changes) ? $first : \sprintf('%s (+%d)', $first, \count($changes) - 1);
    }

    private static function describe(WorkflowChange $change): string
    {
        return trim(\sprintf(
            '%s %s %s%s',
            $change->nature->value,
            $change->subject->value,
            $change->target,
            null === $change->before && null === $change->after ? '' : \sprintf(': %s → %s', $change->before ?? '—', $change->after ?? '—'),
        ));
    }

    /**
     * The files of the workflow that moved since its last revision, from the freshness decision.
     *
     * @return list<array{path: string, change: string}>
     */
    private static function changedFiles(?FreshnessDecision $decision): array
    {
        $changes = [];

        foreach ($decision->reasons ?? [] as $reason) {
            $kind = match ($reason->kind) {
                ReasonKind::FilesAdded => 'added',
                ReasonKind::FilesRemoved => 'removed',
                ReasonKind::FilesChanged => 'changed',
                default => null,
            };

            if (null === $kind) {
                continue;
            }

            foreach ($reason->paths as $path) {
                $changes[] = ['path' => $path, 'change' => $kind];
            }
        }

        return $changes;
    }

    /**
     * @return array{list<Workflow>, list<FileRef>, array<string, StackProfile>, list<array{StackProfile, list<string>, list<string>}>} workflows, uncovered files, the stack of each workflow, and the discoveries Claude has to make
     */
    private function workflowsOf(ProjectRoot $root, StackDocument $stacks, Config $config, InspectionReport $report, ProgressReporter $progress): array
    {
        $workflows = [];
        $uncovered = [];
        $stackOf = [];
        $discoveries = [];
        $inspected = 0;
        $progress->stage('Extraction', \count($stacks->stacks));

        foreach ($stacks->stacks as $stack) {
            $label = self::label($stack);
            $progress->advance($label);
            $adapter = $this->adapters->for($stack->adapter);

            if (!$adapter instanceof AdapterInterface) {
                $report->warnings[] = \sprintf('%s is not documented: no adapter "%s" in this version of DevTools.', $label, $stack->adapter);

                continue;
            }

            ++$inspected;
            $extractor = new PhpReferenceExtractor();
            $found = $adapter->extract($root, $stack, $config, $extractor);
            $report->consoleCalls += $found->consoleCalls;

            if (null !== $found->fallbackCause) {
                $report->fallbacks[] = ['stack' => $label, 'cause' => $found->fallbackCause];
            }

            if (null !== $found->discovery) {
                $discoveries[] = [$stack, $found->discovery, $found->changed];
            }

            // The Claude path hands over complete workflows; native adapters hand over entry points.
            if (null !== $found->workflows) {
                [$stackWorkflows, $stackUncovered, $buildWarnings] = [$found->workflows, $found->uncovered, []];
            } else {
                $built = new WorkflowBuilder($config)->build($root, $stack, $found->candidates, $found->templateDirectories, $extractor, $found->mechanisms, $found->graph, $found->tests);
                [$stackWorkflows, $stackUncovered, $buildWarnings] = [$built->result->workflows, $built->result->uncovered, $built->warnings];
            }

            $report->stacks[] = [
                'stack' => $label,
                'adapter' => $adapter->name(),
                'confidence' => null === $found->fallbackCause && null === $found->workflows ? 'high' : 'medium',
                'uncovered' => \count($stackUncovered),
            ];
            $report->warnings = [...$report->warnings, ...$found->warnings, ...$buildWarnings];
            $workflows = [...$workflows, ...$stackWorkflows];

            foreach ($stackWorkflows as $workflow) {
                $stackOf[$workflow->id->value] = $stack;
            }
            $uncovered = [...$uncovered, ...$stackUncovered];

            $report->filesParsed += $extractor->parsedFiles();

            // The model of this stack is built: what follows reads files, never syntax trees. On a real
            // repository they are hundreds of megabytes, and the bundle runs inside a booted kernel.
            $extractor->release();
        }

        $progress->finish();

        if (0 === $inspected) {
            $report->errors[] = 'No stack of this project has an adapter in this version of DevTools; nothing was documented.';
        }

        return [$workflows, $uncovered, $stackOf, $discoveries];
    }

    /**
     * @param list<Revision> $history
     */
    private function trackingOf(ProjectRoot $root, Workflow $workflow, ?TrackingDocument $old, \DateTimeImmutable $now, VcsState $vcs, array $history): TrackingDocument
    {
        return new TrackingDocument(
            id: $workflow->id,
            type: $workflow->type,
            title: $workflow->title,
            generated: new Generation($now, 'devtools '.Version::current(), GenerationMode::NoAi),
            vcs: $vcs,
            main: $workflow->main,
            satellites: $workflow->satellites,
            files: array_map(fn (FileRef $file): TrackedFile => new TrackedFile($file, $this->hasher->hash($root->absolute($file)) ?? throw new \RuntimeException(\sprintf('The file "%s" of a workflow cannot be read.', $file->path))), $workflow->files),
            tests: $workflow->tests,
            packages: $workflow->packages,
            dependsOn: $workflow->dependsOn,
            confidence: $workflow->confidence,
            producer: $workflow->source,
            status: TrackingStatus::Manual === $old?->status ? TrackingStatus::Manual : TrackingStatus::Fresh,
            history: $history,
            decisions: $workflow->decisions,
            mechanisms: $workflow->mechanisms,
            group: $workflow->group,
        );
    }

    /**
     * @return array<string, TrackingDocument>
     */
    private function previousTracking(DevToolsDirectory $directory, XmlTrackingStore $tracking): array
    {
        $documents = [];

        foreach (glob($directory->path('workflows/*/*.xml')) ?: [] as $file) {
            $document = $tracking->read($file);
            $documents[$document->id->value] = $document;
        }

        ksort($documents, \SORT_STRING);

        return $documents;
    }

    /**
     * The project's glossary (ADR-0037): the terms the model names merged into what the project decided — a
     * definition, a term set aside — then `glossary.md` from its defined terms, and a brief for Claude when
     * some are still to define.
     *
     * @param list<Workflow>             $workflows
     * @param array<string, string|null> $knowledge
     */
    private function glossary(DevToolsDirectory $directory, Config $config, array $workflows, array $knowledge, InspectionOptions $options, InspectionReport $report): Glossary
    {
        $store = new XmlGlossaryStore($this->writer);
        $glossary = $store->read($directory->path('glossary.xml'))->merge(new GlossaryCollector()->collect($workflows));
        $store->write($directory->path('glossary.xml'), $glossary);
        $page = $directory->root->absolute($directory->docs.'/glossary.md');

        if ([] !== $glossary->withStatus(TermStatus::Defined)) {
            $this->writer->write($page, new GlossaryRenderer()->render($glossary, $report->projectName));
        } elseif (is_file($page)) {
            new Filesystem()->remove($page);
        }

        $brief = $directory->path(GlossaryBriefWriter::BRIEF);
        $candidates = $glossary->withStatus(TermStatus::Candidate);

        if ($options->noAi || [] === $candidates) {
            new Filesystem()->remove($brief);

            return $glossary;
        }

        $pages = [];

        foreach ($workflows as $workflow) {
            $pages[$workflow->id->value] = ['title' => $workflow->title, 'page' => $directory->pageRelativePath($workflow->type, $workflow->id, $workflow->group?->directory)];
        }

        new GlossaryBriefWriter($this->writer)->write($brief, DevToolsDirectory::NAME.'/'.GlossaryBriefWriter::DRAFT, $candidates, $pages, array_values(array_filter($knowledge, \is_string(...))), $options->language ?? $config->language($options->fallbackLanguage));
        self::countBrief($report, $brief);

        return $glossary;
    }

    /**
     * A brief for every page Claude has to (re)write: created or rewritten by this run, or never written.
     * Briefs are recomputed on each run; drafts are left for `workflows:apply` to judge.
     *
     * @param array<string, string|null>       $knowledge knowledge key => its file, null while Claude has not written it
     * @param array<string, StackProfile>      $stackOf   workflow identifier => its stack
     * @param list<Workflow>                   $workflows
     * @param array<string, FreshnessDecision> $decisions
     * @param list<TrackingDocument>           $documents
     */
    private function writeBriefs(DevToolsDirectory $directory, Config $config, array $knowledge, array $stackOf, array $workflows, array $decisions, array $documents, WorkflowTypeRegistry $types, InspectionOptions $options, InspectionReport $report, Glossary $glossary = new Glossary()): void
    {
        new Filesystem()->remove([...glob($directory->path('pending/page.*.brief.xml')) ?: [], ...glob($directory->path('pending/page.*.model.xml')) ?: [], ...glob($directory->path('pending/group.*.brief.xml')) ?: []]);

        $byId = [];

        foreach ($documents as $document) {
            $byId[$document->id->value] = $document;
        }

        $briefs = new XmlPageBriefStore($types, $this->writer);
        $models = new ModelXmlSerializer($types);

        foreach ($workflows as $workflow) {
            $document = $byId[$workflow->id->value] ?? null;
            $decision = $decisions[$workflow->id->value];
            $changedNow = \in_array($decision->kind, [DecisionKind::Create, DecisionKind::Rewrite], true);

            if (!$document instanceof TrackingDocument || DecisionKind::ManualStale === $decision->kind || (!$changedNow && GenerationMode::Ai === $document->generated->mode) || (null !== $options->only && $options->only !== $workflow->type->name)) {
                continue;
            }

            $stack = $stackOf[$workflow->id->value];
            $knowledgePath = null === $stack->knowledgeKey ? null : $knowledge[$stack->knowledgeKey] ?? null;

            // A page is not written without knowing how its stack works: its brief waits for the knowledge.
            if (null !== $stack->knowledgeKey && null === $knowledgePath) {
                continue;
            }

            $modelPath = DevToolsDirectory::NAME.'/pending/'.PageBrief::fileName($workflow->id, 'model.xml');
            $this->writer->write($directory->root->absolute($modelPath), $models->serialize(new InspectionResult($stack->knowledgeKey ?? $stack->language, [$workflow])));

            $briefPath = $directory->path('pending/'.PageBrief::fileName($workflow->id, 'brief.xml'));
            $briefs->write($briefPath, new PageBrief(
                workflow: $workflow->id,
                type: $workflow->type,
                revision: $document->lastRevision()->at,
                // The last revision is still DevTools' own until Claude writes it: the writing completes it,
                // however many inspections ran in between (a brief must not change from one run to the next).
                amend: GenerationMode::NoAi === $document->generated->mode,
                promptVersion: 'page/4',
                promptPath: Resources::path('prompts/page/v4.md'),
                language: $options->language ?? $config->language($options->fallbackLanguage),
                modelPath: $modelPath,
                pagePath: $directory->pageRelativePath($workflow->type, $workflow->id, $workflow->group?->directory),
                knowledgePath: $knowledgePath,
                reasons: [$document->lastRevision()->reason],
                sections: PageDraft::expectedSections(),
                changes: self::changedFiles($decisions[$workflow->id->value] ?? null),
                draftPath: DevToolsDirectory::NAME.'/pending/'.PageBrief::fileName($workflow->id, 'draft.md'),
                facts: array_map(self::describe(...), $report->changes[$workflow->id->value] ?? []),
                terms: $glossary->of($workflow->id->value),
            ));
            self::countBrief($report, $briefPath, $directory->root->absolute($modelPath));
        }

        $this->writeGroupBriefs($directory, $config, $workflows, $options, $report);
    }

    /**
     * One brief per group whose summary is still to write (ADR-0045).
     *
     * ⚠️ Only when the summary is missing: the facts of a group page are rewritten by every inspection that
     * touches one of its routes, and asking Claude again each time would make the cheapest page of the
     * documentation the most expensive one.
     *
     * @param list<Workflow> $workflows
     */
    private function writeGroupBriefs(DevToolsDirectory $directory, Config $config, array $workflows, InspectionOptions $options, InspectionReport $report): void
    {
        $groups = [];

        foreach ($workflows as $workflow) {
            if (null === $workflow->group || (null !== $options->only && $options->only !== $workflow->type->name)) {
                continue;
            }

            $groups[$workflow->type->name."\0".$workflow->group->directory][] = $workflow;
        }

        $briefs = new XmlGroupBriefStore();

        foreach ($groups as $members) {
            $group = $members[0]->group ?? throw new \LogicException('A grouped workflow was collected without its group.');
            $type = $members[0]->type;
            $pagePath = $directory->docs.'/'.DevToolsDirectory::groupPageInDocs($type, $group->directory);

            if (self::writtenSummary($directory->root->absolute($pagePath)) instanceof ParsedPage) {
                continue;
            }

            $briefPath = $directory->path('pending/'.GroupBrief::fileName($type, $group->directory, 'brief.xml'));
            $briefs->write($briefPath, new GroupBrief(
                type: $type,
                directory: $group->directory,
                title: $group->title,
                promptVersion: 'group/2',
                promptPath: Resources::path('prompts/group/v2.md'),
                language: $options->language ?? $config->language($options->fallbackLanguage),
                pagePath: $pagePath,
                routes: array_map(static fn (Workflow $member): array => [
                    'route' => $member->main->name,
                    'title' => $member->title,
                    'page' => $directory->docs.'/'.DevToolsDirectory::pageInDocs($member->type, $member->id, $group->directory),
                ], $members),
                draftPath: DevToolsDirectory::NAME.'/pending/'.GroupBrief::fileName($type, $group->directory, 'draft.md'),
            ));
            self::countBrief($report, $briefPath);
        }
    }

    /**
     * The knowledge of every stack: the project's, or the one DevTools ships (copied on first use), or a brief
     * asking Claude to write it.
     *
     * @return array<string, string|null> knowledge key => file relative to the project, null while missing
     */
    private function knowledge(DevToolsDirectory $directory, StackDocument $stacks, Config $config, InspectionOptions $options, InspectionReport $report): array
    {
        if (!$options->noAi) {
            new Filesystem()->remove(glob($directory->path('pending/knowledge.*.brief.xml')) ?: []);
        }

        $library = KnowledgeLibrary::forProject($directory->root, $config, $this->writer);
        $report->knowledgeLibrary = $library->path;
        $provider = new KnowledgeProvider($this->writer, $library);
        $knowledge = [];

        foreach ($stacks->stacks as $stack) {
            if (null === $stack->knowledgeKey || \array_key_exists($stack->knowledgeKey, $knowledge)) {
                continue;
            }

            $knowledge[$stack->knowledgeKey] = $provider->provide($directory, $stack->knowledgeKey);

            if (null === $knowledge[$stack->knowledgeKey] && !$options->noAi) {
                $briefPath = $directory->path('pending/'.KnowledgeBrief::fileName($stack->knowledgeKey, 'brief.xml'));
                new XmlKnowledgeBriefStore($this->writer)->write($briefPath, new KnowledgeBrief(
                    key: $stack->knowledgeKey,
                    language: $stack->language,
                    framework: $stack->framework,
                    version: $stack->version,
                    canvasPath: KnowledgeCanvas::path(),
                    promptPath: Resources::path('prompts/knowledge/v2.md'),
                    draftPath: DevToolsDirectory::NAME.'/pending/'.KnowledgeBrief::fileName($stack->knowledgeKey, 'draft.md'),
                ));
                self::countBrief($report, $briefPath);
            }
        }

        return $knowledge;
    }

    /**
     * A brief for every stack of the Claude path that needs a discovery — whole, or limited to new files and to
     * the files of entry points that changed (ADR-0057) — once its knowledge exists.
     *
     * @param list<array{StackProfile, list<string>, list<string>}> $discoveries
     * @param array<string, string|null>                            $knowledge
     */
    private function writeDiscoveryBriefs(DevToolsDirectory $directory, Config $config, array $discoveries, array $knowledge, InspectionReport $report): void
    {
        new Filesystem()->remove(glob($directory->path('pending/discovery.*.brief.xml')) ?: []);

        foreach ($discoveries as [$stack, $limitedTo, $changed]) {
            $knowledgePath = null === $stack->knowledgeKey ? null : $knowledge[$stack->knowledgeKey] ?? null;

            if (null !== $stack->knowledgeKey && null === $knowledgePath) {
                continue;
            }

            $slug = Discovery::slug($stack);
            $briefPath = $directory->path('pending/'.DiscoveryBrief::fileName($slug, 'brief.xml'));
            new XmlDiscoveryBriefStore($this->writer)->write($briefPath, new DiscoveryBrief(
                slug: $slug,
                root: $stack->root,
                sourceDirectories: $stack->sourceDirs,
                excludes: $stack->excludedDirs,
                knowledgePath: $knowledgePath,
                types: array_map(static fn (WorkflowType $type): string => $type->name, new WorkflowTypeRegistry($config->customTypes)->all()),
                schemaPath: Resources::path('schemas/inspection-model.xsd'),
                promptPath: Resources::path('prompts/discovery/v2.md'),
                limitedTo: $limitedTo,
                draftPath: DevToolsDirectory::NAME.'/pending/'.DiscoveryBrief::fileName($slug, 'draft.xml'),
                changed: $changed,
            ));
            self::countBrief($report, $briefPath);
        }
    }

    /**
     * A brief counts once written, with the bytes it really takes: the estimate of what the redaction will
     * cost is derived from these, never guessed (ADR-0042).
     */
    private static function countBrief(InspectionReport $report, string ...$paths): void
    {
        foreach ($paths as $path) {
            ++$report->briefsWritten;
            $report->briefBytes += is_file($path) ? (int) filesize($path) : 0;
        }
    }

    /**
     * The page of every group, written after the pages it lists (ADR-0045): the table of its routes, the
     * state machine of the resource, and the summary Claude wrote for it, kept across factual rewrites.
     *
     * A group whose last workflow disappeared loses its page with `--prune`, as its routes do: a directory
     * holding nothing but a README is a link the menu no longer makes. A group whose last workflow MOVED to
     * another directory loses it on every run, as the page itself did: nothing was deleted from the code.
     *
     * @param list<Workflow>         $workflows
     * @param list<TrackingDocument> $orphans   kept with their pages: their group keeps its README
     * @param list<TrackingDocument> $pruned    deleted with their pages, by `--prune`
     * @param array<string, string>  $vacated   type and directory => README, of the groups a page moved out of
     */
    private function writeGroupPages(DevToolsDirectory $directory, array $workflows, array $orphans, array $pruned, array $vacated, InspectionOptions $options, InspectionReport $report): void
    {
        $groups = [];

        foreach ($workflows as $workflow) {
            if (null === $workflow->group || (null !== $options->only && $options->only !== $workflow->type->name)) {
                continue;
            }

            $groups[$workflow->type->name."\0".$workflow->group->directory][] = $workflow;
        }

        foreach ($groups as $members) {
            $group = $members[0]->group ?? throw new \LogicException('A grouped workflow was collected without its group.');
            $file = $directory->groupPageFile($members[0]->type, $group->directory);
            $page = new GroupPageRenderer()->render($group, $members, self::writtenSummary($file));

            if ($this->writer->write($file, $page)) {
                ++$report->pagesWritten;
                $report->bytesWritten += \strlen($page);
            }
        }

        $dead = $vacated;

        foreach ($options->prune ? $pruned : [] as $gone) {
            if (null !== $gone->group && (null === $options->only || $options->only === $gone->type->name)) {
                $dead[$gone->type->name."\0".$gone->group->directory] = $directory->groupPageFile($gone->type, $gone->group->directory);
            }
        }

        // An orphan kept without `--prune` still has its page in the directory: the README that lists it stays.
        $kept = [];

        foreach ($orphans as $orphan) {
            if (null !== $orphan->group) {
                $kept[$orphan->type->name."\0".$orphan->group->directory] = true;
            }
        }

        $files = array_values(array_diff_key($dead, $groups, $kept));
        new Filesystem()->remove($files);

        // The directory of a group that lost every route goes with its README: an empty folder in the
        // documentation is a question the next reader has to answer for nothing.
        foreach ($files as $file) {
            $folder = \dirname($file);

            if (is_dir($folder) && [] === (glob($folder.'/*') ?: [])) {
                new Filesystem()->remove($folder);
            }
        }

        self::sweepAbandonedGroups($directory, $workflows, $groups, $kept, $options);
    }

    /**
     * ⚠️ The group pages an earlier run left behind: before 3.7.1, a page that moved to another group left
     * the README of the one it came from, and nothing remembers that move any more — the tracking file
     * already names the new directory. Found on an application whose list routes had moved next to their
     * export routes: four directories held nothing but a README linking to a page that was elsewhere.
     *
     * A directory holding nothing but a group page, that no workflow is written in, goes. Only a page
     * DevTools wrote, recognised by its header: a README someone wrote by hand is none of its business.
     *
     * @param list<Workflow>                $workflows
     * @param array<string, list<Workflow>> $groups    type and directory => the workflows written there
     * @param array<string, true>           $kept      type and directory => an orphan kept there
     */
    private static function sweepAbandonedGroups(DevToolsDirectory $directory, array $workflows, array $groups, array $kept, InspectionOptions $options): void
    {
        $types = [];

        foreach ($workflows as $workflow) {
            if (null === $options->only || $options->only === $workflow->type->name) {
                $types[$workflow->type->name] = $workflow->type;
            }
        }

        foreach ($types as $type) {
            foreach (glob($directory->groupPageFile($type, '*')) ?: [] as $readme) {
                $folder = \dirname($readme);
                $key = $type->name."\0".basename($folder);

                if (isset($groups[$key]) || isset($kept[$key]) || ['README.md'] !== array_map(basename(...), glob($folder.'/*') ?: [])) {
                    continue;
                }

                if (1 === preg_match('/\A# [^\n]*\n`[^`\n]+` · type: '.preg_quote($type->name, '/').' · /', (string) file_get_contents($readme))) {
                    new Filesystem()->remove($folder);
                }
            }
        }
    }

    /**
     * The summary of a group page, when Claude wrote it.
     */
    private static function writtenSummary(string $pageFile): ?ParsedPage
    {
        if (!is_file($pageFile)) {
            return null;
        }

        $page = new PageParser()->parse((string) file_get_contents($pageFile));

        return MarkdownWriter::EMPTY === ($page->sectionNamed(GroupPageSection::Summary->value) ?? MarkdownWriter::EMPTY) ? null : $page;
    }

    /**
     * The current page, when Claude wrote parts of it: a factual rewrite keeps them.
     */
    /**
     * Brings a page back in step with the current template, when the freshness found nothing to rewrite.
     *
     * ⚠️ **The comparison is the detection.** The decision is `Keep`, so the facts are unchanged by
     * definition: rendering the workflow again must give back the file byte for byte. When it does not,
     * the file was written by another version of the template — French section titles before v3, a French
     * history header before v3.1 — and it is the file that is behind. Listing the labels that changed
     * would have been whack-a-mole; two of them had already escaped.
     *
     * ⚠️ **Nothing else changes**: same facts, same prose, same tracking file. It is not a documentation
     * event. A revision would add a line nobody can act on to every history of every project, and setting
     * the tracking to `no-ai` would ask Claude to confirm a prose that was carried over verbatim.
     *
     * ⚠️ It happens here, on the pages the freshness leaves alone, because those are exactly the ones a
     * lazy migration never reaches: a workflow whose code never moves keeps the old template for ever —
     * 22 pages of 133 on one real project, 29 of 114 on another.
     *
     * ⚠️ A page marked `manual` is left alone, as it is everywhere else: its owner took it over.
     */
    private function migrateTemplate(DevToolsDirectory $directory, Workflow $workflow, TrackingDocument $old, RenderingContext $context, InspectionReport $report): void
    {
        $pageFile = $directory->pageFile($workflow->type, $workflow->id, $workflow->group?->directory);

        if (TrackingStatus::Manual === $old->status || !is_file($pageFile)) {
            return;
        }

        $page = new PageRenderer()->render($workflow, $old->history, $context, self::writtenPage($pageFile));

        if ($page === file_get_contents($pageFile)) {
            return;
        }

        if ($this->writer->write($pageFile, $page)) {
            ++$report->pagesWritten;
            $report->bytesWritten += \strlen($page);
        }
    }

    private static function writtenPage(string $pageFile): ?ParsedPage
    {
        if (!is_file($pageFile)) {
            return null;
        }

        $page = new PageParser()->parse((string) file_get_contents($pageFile));

        return MarkdownWriter::EMPTY === $page->section(PageSection::Summary) ? null : $page;
    }

    private static function label(StackProfile $stack): string
    {
        return \sprintf('%s (%s)', ucfirst($stack->framework ?? $stack->language), $stack->root);
    }
}
