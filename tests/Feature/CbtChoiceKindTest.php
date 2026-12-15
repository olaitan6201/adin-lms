<?php

namespace Tests\Feature;

use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;
use Tests\Support\StoredJson;

/**
 * The two choice kinds at the authoring boundary: multiple choice names its own options and picks one of
 * them, true or false takes no options at all and answers with one of the two fixed words.
 */
class CbtChoiceKindTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_multiple_choice_stores_its_options_and_the_accepted_answer_as_the_key(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Choices',
            'kind' => 'mcq',
            'prompt' => 'Which switch is safer?',
            'options' => ['Unsafe', 'Safe', 'Depends'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        $version = QuestionVersion::sole();
        $this->assertSame('mcq', $version->kind->value);
        $this->assertSame(['Unsafe', 'Safe', 'Depends'], $version->options);
        $this->assertSame(
            StoredJson::ordered(['accepted' => ['Safe'], 'guide' => '', 'keywords' => []]),
            StoredJson::ordered($version->marking_key),
        );
    }

    public function test_an_accepted_answer_outside_the_options_is_refused_and_nothing_is_filed(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Choices',
            'kind' => 'mcq',
            'prompt' => 'Which switch is safer?',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Something the candidate never sees',
        ])->assertSessionHasErrors('accepted');
        $this->assertStringContainsString(
            'Choose the accepted answer from the choices.',
            session('errors')->first('accepted'),
        );
        $this->assertSame(0, QuestionVersion::count());
        $this->assertSame(0, QuestionBank::count());
    }

    public function test_options_outside_the_two_to_ten_band_and_an_empty_or_repeated_option_are_refused(): void
    {
        $refuse = function (array $options, string $field): void {
            $this->as($this->officer)->post('/admin/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Choices',
                'kind' => 'mcq',
                'prompt' => 'Which switch is safer?',
                'options' => $options,
                'accepted' => $options[0] ?? 'Only',
            ])->assertSessionHasErrors($field);
        };
        $refuse(['Only one'], 'options');
        $refuse(range('A', 'K'), 'options');
        $refuse(['Safe', ''], 'options.1');
        $refuse(['Safe', 'Safe'], 'options');
        $refuse(['  ', 'Safe'], 'options.0');
        $this->assertSame(0, QuestionBank::count());
    }

    public function test_true_false_needs_no_options_and_stores_the_fixed_pair_with_one_accepted_word(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Statements',
            'kind' => 'true_false',
            'prompt' => 'Light is a form of energy.',
            'accepted' => 'True',
        ])->assertSessionHasNoErrors();

        $version = QuestionVersion::sole();
        $this->assertSame(['True', 'False'], $version->options);
        $this->assertSame(
            StoredJson::ordered(['accepted' => ['True'], 'guide' => '', 'keywords' => []]),
            StoredJson::ordered($version->marking_key),
        );
    }

    public function test_true_false_folds_the_case_it_was_given_and_ignores_options_the_wire_should_not_have_sent(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Statements',
            'kind' => 'true_false',
            'prompt' => 'Sound travels faster than light.',
            'options' => ['Yes', 'No', 'Maybe'],
            'accepted' => '  false  ',
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            StoredJson::ordered(['accepted' => ['False'], 'guide' => '', 'keywords' => []]),
            StoredJson::ordered(QuestionVersion::sole()->marking_key),
        );
    }

    public function test_a_true_false_answer_that_is_neither_word_is_refused_with_the_server_sentence(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Statements',
            'kind' => 'true_false',
            'prompt' => 'Every mammal lays an egg.',
            'accepted' => 'Sometimes',
        ])->assertSessionHasErrors('accepted');
        $this->assertStringContainsString(
            'Select True or False.',
            session('errors')->first('accepted'),
        );

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Statements',
            'kind' => 'true_false',
            'prompt' => 'Every mammal lays an egg.',
        ])->assertSessionHasErrors('accepted');
        $this->assertSame(0, QuestionVersion::count());
    }
}
