<?php

namespace App\Enums\Assessment;

enum AssessmentEvent: string
{
    case ScoreRecorded = 'score.recorded';
    case ScoreModerated = 'score.moderated';
    case PeerReviewConfigured = 'peer.configured';
    case PeerReviewAssigned = 'peer.assigned';
    case PeerReviewSubmitted = 'peer.submitted';
    case PeerReviewDeclined = 'peer.declined';
    case AssignmentConfigured = 'assignment.configured';
    case AssignmentRevised = 'assignment.revised';
    case AssignmentReturned = 'assignment.returned';
    case ExaminationScheduled = 'examination.scheduled';
    case ExamStarted = 'exam.started';
    case SaveRejected = 'exam.save_rejected';
    case ExamSubmitted = 'exam.submitted';
    case QuestionAwards = 'exam.question_awards';
    case AccommodationApproved = 'exam.accommodation';
    case GradeCalculated = 'grade.calculated';
    case GradebookActivated = 'gradebook.activate';
    case PolicyAmended = 'gradebook.amend';
    case GradeExported = 'grade.export';
    case CorrectionRequested = 'grade.correct';
    case GradeApproved = 'grade.approve';
    case GradePublished = 'grade.publish';
}
