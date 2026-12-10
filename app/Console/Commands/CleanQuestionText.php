<?php

namespace App\Console\Commands;

use App\Models\TestQuestion;
use App\Models\UnitQuiz;
use App\Services\QuestionTextSanitizer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class CleanQuestionText extends Command
{
    protected $signature = 'questions:clean-plain-text
        {--dry-run : Laporkan perubahan tanpa menyimpan}
        {--apply : Terapkan pembersihan pada data soal}';

    protected $description = 'Bersihkan markup dan entitas HTML dari soal tersimpan.';

    // FR-A05, FR-A11: legacy question cleanup is explicit and supports a non-mutating preview.
    public function handle(QuestionTextSanitizer $sanitizer): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pilih tepat satu mode: --dry-run atau --apply.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $changedRows = 0;
        $changedFields = 0;
        $examples = [];

        foreach ([
            'test_questions' => TestQuestion::query(),
            'unit_quizzes' => UnitQuiz::query(),
        ] as $table => $query) {
            $query->orderBy('id')->chunkById(100, function ($records) use (
                $sanitizer,
                $dryRun,
                $table,
                &$changedRows,
                &$changedFields,
                &$examples,
            ): void {
                foreach ($records as $record) {
                    $cleaned = $this->cleanFields($record, $sanitizer);
                    $changes = [];

                    foreach ($cleaned as $field => $value) {
                        if ($record->getAttribute($field) !== $value) {
                            $changes[$field] = [
                                'before' => $record->getAttribute($field),
                                'after' => $value,
                            ];
                        }
                    }

                    if ($changes === []) {
                        continue;
                    }

                    $changedRows++;
                    $changedFields += count($changes);
                    foreach ($changes as $field => $change) {
                        if (count($examples) < 5) {
                            $examples[] = [
                                'table' => $table,
                                'id' => $record->getKey(),
                                'field' => $field,
                                'before' => $this->previewValue($change['before']),
                                'after' => $this->previewValue($change['after']),
                            ];
                        }
                    }

                    if (! $dryRun) {
                        $record->forceFill(array_map(
                            fn (array $change): mixed => $change['after'],
                            $changes,
                        ))->save();
                    }
                }
            });
        }

        $this->info(($dryRun ? 'Dry-run' : 'Penerapan').' selesai.');
        $this->line("Baris soal berubah: {$changedRows}");
        $this->line("Field berubah: {$changedFields}");
        foreach ($examples as $example) {
            $this->line(sprintf(
                '%s#%s %s: "%s" => "%s"',
                $example['table'],
                $example['id'],
                $example['field'],
                $example['before'],
                $example['after'],
            ));
        }

        return self::SUCCESS;
    }

    // FR-A05, FR-A11: prepare all text fields without persisting when the command is in dry-run mode.
    private function cleanFields(Model $record, QuestionTextSanitizer $sanitizer): array
    {
        $fields = [
            'question_text' => $sanitizer->sanitize($record->question_text),
            'explanation' => $sanitizer->sanitize($record->explanation),
        ];

        $options = $record->options;
        if (is_array($options)) {
            $fields['options'] = array_map(
                fn (mixed $option): mixed => is_string($option)
                    ? $sanitizer->sanitize($option)
                    : $option,
                $options,
            );
        }

        return $fields;
    }

    private function previewValue(mixed $value): string
    {
        $text = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;

        return mb_strlen($text) > 120 ? mb_substr($text, 0, 117).'...' : $text;
    }
}
