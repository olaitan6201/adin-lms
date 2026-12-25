<?php

namespace Tests\Feature\Learning;

use App\Enums\Learning\LessonKind;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\AcademicAccess;
use Tests\Support\AuthorsCourseContent;

/**
 * The chapter manuscript as one authored piece of writing: outcomes, explanation, worked and practical
 * examples, exercises, revision questions, a summary and its reading list, with the quiz it links to.
 *
 * Sections are markdown headings inside one body, so a save that reordered or truncated them would leave every
 * count above it still green. The quiz travels the same way — a link in the manuscript — which makes the body
 * the source of the lesson's quiz list rather than a second register that can drift from it.
 */
class ChapterManuscriptTest extends LearningTestCase
{
    use AcademicAccess, AuthorsCourseContent;

    /** @var list<string> */
    private const SECTIONS = [
        'Learning outcomes',
        'Introduction',
        'Worked example',
        'Practical exercise',
        'Exercises',
        'Revision questions',
        'Summary',
        'Reading list',
    ];

    public function test_a_chapter_keeps_every_section_in_order_with_the_quiz_it_links(): void
    {
        $this->actingAs($this->teacher);
        $quiz = $this->quizFor($this->offering);
        $authored = $this->manuscript(quiz: "{$this->base}#item-{$quiz->id}");

        $chapter = $this->draft('Tracing an algorithm', 4, LessonKind::Chapter, $authored);
        $this->assertDatabaseHas('module_quizzes', [
            'module_id' => $chapter->id,
            'assessment_item_id' => $quiz->id,
        ]);

        $this->publish($chapter);
        $this->assertSectionOrder((string) $chapter->fresh()->body, $authored);
        $this->get($this->base)->assertInertia(fn (Page $page) => $page
            ->where('lessons.1.title', 'Tracing an algorithm')
            ->where('lessonKinds', ['chapter', 'overview', 'topic', 'weekly']));

        $this->actingAs($this->learner)
            ->get($this->play)
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->where('lessons.1.body', function (?string $body) use ($authored, $quiz): bool {
                $this->assertSectionOrder((string) $body, $authored);
                $this->assertStringContainsString("#item-{$quiz->id}", (string) $body);

                return true;
            }));

        // The manuscript is the source, so a chapter whose link was deleted has no quiz left to sit.
        $this->actingAs($this->teacher);
        $this->post("{$this->base}/lessons/{$chapter->id}", $this->lessonPayload(
            title: $chapter->title,
            body: $this->manuscript(),
            position: $chapter->position,
            kind: LessonKind::Chapter->value,
            published: true,
        ))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('module_quizzes', ['module_id' => $chapter->id]);

        $this->academicUser();
        $this->get("/admin/content/{$this->offering->id}")->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('counts.lessons', 2)
            ->where('checks', fn (Collection $rows): bool => $this->check($rows, 'Worked examples') === '1 of 2 chapters include one'
                && $this->check($rows, 'Practical examples') === '1 of 2 chapters include one'
                && $this->check($rows, 'Exercises and revision questions') === '1 of 2 chapters include them'
                && $this->check($rows, 'Summary and references') === '1 of 2 chapters include them'));
    }

    /**
     * The manuscript as a person writes it: every section of a chapter, in teaching order, ending with the
     * quiz link that attaches the sitting to this lesson.
     */
    private function manuscript(?string $quiz = null): string
    {
        $sections = [
            'Learning outcomes' => 'State the cost of each strategy in growth terms.',
            'Introduction' => 'A chapter opens where the reader already is.',
            'Worked example' => 'Count the comparisons the first loop makes.',
            'Practical exercise' => 'Measure the same loop against your own data.',
            'Exercises' => 'Rewrite the routine so it halves its reads.',
            'Revision questions' => 'Explain why a constant factor drops out.',
            'Summary' => 'The growth class decides, not the clock speed.',
            'Reading list' => 'Course text section 2.3.',
        ];

        $body = '';
        foreach ($sections as $heading => $text) {
            $body .= "## {$heading}
{$text}

";
        }

        return trim($body)."\n## Chapter quiz\n[Sit the chapter quiz]({$quiz})
";
    }

    /** Checks the stored manuscript against the text it was authored from, heading by heading. */
    private function assertSectionOrder(string $stored, string $authored): void
    {
        $previous = -1;
        foreach (self::SECTIONS as $heading) {
            $found = mb_strpos($stored, "## {$heading}");
            $this->assertNotFalse($found, "The {$heading} section never reached the stored manuscript.");
            $this->assertSame($found, mb_strpos($authored, "## {$heading}"), "The {$heading} section moved within the manuscript.");
            $this->assertGreaterThan($previous, $found, "The {$heading} section is out of the authored order.");
            $previous = $found;
        }
    }

    /** @param  Collection<int, array{label: string, value: string, attention: bool}>  $rows */
    private function check(Collection $rows, string $label): string
    {
        return (string) $rows->firstWhere('label', $label)['value'];
    }
}
