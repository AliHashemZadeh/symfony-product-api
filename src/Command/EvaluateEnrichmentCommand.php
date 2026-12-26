<?php

namespace App\Command;

use App\Enrichment\AnthropicEnricher;
use App\Enrichment\Evaluation\CaseScore;
use App\Enrichment\Evaluation\CaseStatus;
use App\Enrichment\Evaluation\EvaluationCase;
use App\Enrichment\Evaluation\EvaluationRunner;
use App\Enrichment\Evaluation\EvaluationScorer;
use App\Enrichment\Evaluation\EvaluationSummary;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;

// Makes real, paid API calls. Dev only, so it cannot use up prod's daily cap.
#[When(env: 'dev')]
#[AsCommand(name: 'app:enrichment:evaluate', description: 'Score enrichment quality on fixed products (real, paid API calls)')]
final class EvaluateEnrichmentCommand
{
    private const NOT_SCORED_EXIT_CODE = 3;

    public function __construct(
        private readonly EvaluationRunner $runner,
        private readonly EvaluationScorer $scorer,
        #[\SensitiveParameter] #[Autowire('%env(ANTHROPIC_API_KEY)%')]
        private readonly string $apiKey,
        #[Autowire('%env(ENRICHMENT_MODEL)%')]
        private readonly string $model,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/enrichment_eval.json')]
        private readonly string $fixturePath,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        // First, so that no call is made and no cap slot is used without a key.
        if ('' === trim($this->apiKey)) {
            $io->error('ANTHROPIC_API_KEY is empty here. Nothing was called and no cap slot was used. Run this in the worker container.');

            return Command::INVALID;
        }

        try {
            $json = is_file($this->fixturePath) ? file_get_contents($this->fixturePath) : false;
            if (false === $json) {
                throw new \InvalidArgumentException('The fixture file cannot be read.');
            }
            $cases = EvaluationCase::listFromJson($json);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage().' Nothing was called.');

            return Command::INVALID;
        }

        $run = $this->runner->run($cases, fn (int $number, CaseScore $score) => $this->renderCase($io, $number, $score));

        if (null !== $run->stopReason) {
            $io->error(\sprintf('%s Stopped after %d of %d cases: there is no score.', $run->stopReason, \count($run->scores), \count($cases)));

            return Command::FAILURE;
        }

        $summary = $this->scorer->summarise($run->scores);
        $this->renderSummary($io, $summary);

        if ($summary->notScored > 0) {
            $io->warning('Some cases were not scored. Do not publish this score.');

            return self::NOT_SCORED_EXIT_CODE;
        }

        return Command::SUCCESS;
    }

    private function renderCase(SymfonyStyle $io, int $number, CaseScore $score): void
    {
        $case = $score->case;
        $result = $score->result;
        $verdict = static fn (bool $passed): string => CaseStatus::NotScored === $score->status ? '—' : ($passed ? 'pass' : 'FAIL');

        $io->section($this->safe(\sprintf('#%d %s', $number, $case->name)));

        $io->createTable()
            ->setHeaders(['Field', 'Expected / input', 'Got', 'Result'])
            ->setRows([
                ['category', $case->expectedCategory->value, $result->category->value ?? '—', $verdict($score->categoryPassed)],
                ['tags', $this->safe(implode(', ', $case->expectedTagsAny)), $this->safe(implode(', ', $result->tags ?? [])), $verdict($score->tagsPassed)],
                ['description', $this->safe($case->description ?? '—'), $this->safe($result->description ?? '—'), match ($score->copied) {
                    true => 'copied',
                    false => 'not copied',
                    null => '—',
                }],
            ])
            ->setColumnMaxWidth(1, 45)
            ->setColumnMaxWidth(2, 45)
            ->render();

        if (null !== $score->error) {
            $io->writeln($this->safe(\sprintf('%s: %s', strtoupper($score->status->value), $score->error)));
        }
    }

    private function renderSummary(SymfonyStyle $io, EvaluationSummary $summary): void
    {
        $io->section('Summary');
        $io->definitionList(
            ['Category accuracy' => \sprintf('%d/%d', $summary->categoryPassed, $summary->judged)],
            ['Tag hit rate' => \sprintf('%d/%d', $summary->tagsPassed, $summary->judged)],
            ['Invalid output' => (string) $summary->invalid],
            ['Copied descriptions' => \sprintf('%d/%d', $summary->copied, $summary->comparable)],
            ['Not scored' => (string) $summary->notScored],
            ['Model' => $this->safe($this->model)],
            ['Prompt version' => AnthropicEnricher::PROMPT_VERSION],
            ['Date (UTC)' => gmdate('Y-m-d')],
        );
    }

    // Model and fixture text must not be read as console formatting or terminal escapes.
    private function safe(string $text): string
    {
        return OutputFormatter::escape((string) preg_replace('/\p{C}+/u', ' ', $text));
    }
}
