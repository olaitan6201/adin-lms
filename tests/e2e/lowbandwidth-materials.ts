import { createHash, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { clearDemoLessonProgress, dbAll, dbDo, demoOfferingId } from './write-flow-db';

/** The lesson the demo campus publishes to every learner, which is the one the player opens first. */
function firstLesson(): { id: string; body: string | null; author: string } {
    const [lesson] = dbAll(
        `select m.id, m.body, (select l.user_id from teaching_allocations t
           join lecturers l on l.id = t.lecturer_id where t.offering_id = m.offering_id limit 1) as author
         from modules m where m.offering_id = ? order by m.position limit 1`,
        demoOfferingId(),
    ) as { id: string; body: string | null; author: string }[];
    if (lesson === undefined || lesson.author === null) {
        throw new Error('Fixture gap: the demo offering has no lesson with an allocated lecturer.');
    }

    return lesson;
}

const WEBVTT = 'WEBVTT\n\n00:00:01.000 --> 00:00:04.000\nThe lecturer opens the register.\n\n'
    + '00:00:04.500 --> 00:00:08.000\nA thin link still carries these words.\n';

/** A header-only WebM: the player asks for metadata, and the caption track is what the journey reads. */
const WEBM = Buffer.concat([Buffer.from('1a45dfa3', 'hex'), Buffer.alloc(28, 2)]);

export const HANDOUT_FILE = 'slow-link-handout.txt';

export const HANDOUT = 'Typed on a thin link: the handout arrives whole or not at all, never half.';

export const TRANSCRIPT = 'The lecturer opens the register and names today\'s objective. A slow connection still'
    + ' carries these words as text, and the transcript below repeats them.';

/** Puts bytes on the private disk the way PrivateUpload does and returns the row that describes them. */
function store(key: string, filename: string, mediaType: string, body: Buffer): string {
    const id = randomUUID();
    const path = join('storage/app/private', key);
    mkdirSync(dirname(path), { recursive: true, mode: 0o700 });
    writeFileSync(path, body, { mode: 0o600 });
    dbDo(
        `insert into files (id,object_key,filename,media_type,size_bytes,checksum,validation_status)
         values (?,?,?,?,?,?, 'validated')`,
        id, key, filename, mediaType, body.byteLength, createHash('sha256').update(body).digest('hex'),
    );

    return id;
}

export type SlowLinkLesson = {
    lessonId: string;
    lectureId: string;
    handoutId: string;
    captionCues: number;
    restore: () => void;
};

/**
 * Gives the demo lesson a lecture recording with a caption track and transcript, plus a keepable handout.
 *
 * Nothing in the shipped seeder carries captions, and the stream door only serves a validated upload under
 * the `learning/` prefix whose caption row is `text/vtt`, so this writes both the rows and the bytes rather
 * than hoping a reading exists. Every row and file it makes comes back out again, along with the completion the
 * visit earns: one run database serves every spec in the shard, and a leftover download would move another
 * journey's counts.
 */
export function supplyLectureWithCaptions(): SlowLinkLesson {
    const lesson = firstLesson();
    const lecture = randomUUID();
    const handout = randomUUID();
    const mediaKey = `learning/${randomUUID()}`;
    const captionKey = `learning/${randomUUID()}`;
    const handoutKey = `learning/${randomUUID()}`;
    const media = store(mediaKey, 'slow-link-lecture.webm', 'video/webm', WEBM);
    const caption = store(captionKey, 'slow-link-lecture.vtt', 'text/vtt', Buffer.from(WEBVTT, 'utf8'));
    const handoutFile = store(handoutKey, HANDOUT_FILE, 'text/plain', Buffer.from(HANDOUT, 'utf8'));

    dbDo('insert into learning_materials (id,module_id,title,download_allowed) values (?,?,?,0)',
        lecture, lesson.id, 'Slow-link lecture');
    dbDo(
        `insert into material_versions (id,material_id,revision,file_id,caption_file_id,transcript,created_at,created_by)
         values (?,?,1,?,?,?,datetime('now'),?)`,
        randomUUID(), lecture, media, caption, TRANSCRIPT, lesson.author,
    );
    dbDo('insert into learning_materials (id,module_id,title,download_allowed) values (?,?,?,1)',
        handout, lesson.id, 'Slow-link handout');
    dbDo(
        `insert into material_versions (id,material_id,revision,file_id,created_at,created_by)
         values (?,?,1,?,datetime('now'),?)`,
        randomUUID(), handout, handoutFile, lesson.author,
    );
    // The reader mounts a material only where the lesson body places it, which is how a lecturer attaches one.
    dbDo('update modules set body = coalesce(body || char(10) || char(10), ?) || ? || char(10) || char(10) || ? where id = ?',
        '', `{{resource:${lecture}}}`, `{{resource:${handout}}}`, lesson.id);

    clearDemoLessonProgress();

    return {
        lessonId: lesson.id,
        lectureId: lecture,
        handoutId: handout,
        captionCues: (WEBVTT.match(/-->/g) ?? []).length,
        restore: () => {
            clearDemoLessonProgress();
            dbDo('update modules set body = ? where id = ?', lesson.body, lesson.id);
            dbDo('delete from material_versions where material_id in (?,?)', lecture, handout);
            dbDo('delete from learning_materials where id in (?,?)', lecture, handout);
            dbDo('delete from files where object_key in (?,?,?)', mediaKey, captionKey, handoutKey);
            for (const key of [mediaKey, captionKey, handoutKey]) {
                const path = join('storage/app/private', key);
                if (existsSync(path)) {
                    unlinkSync(path);
                }
            }
        },
    };
}
