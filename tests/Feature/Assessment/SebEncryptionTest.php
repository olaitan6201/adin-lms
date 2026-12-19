<?php

namespace Tests\Feature\Assessment;

use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\ExamIntegrity;
use App\Services\Assessment\SebConfig;
use RuntimeException;
use Tests\Support\BuildsStrictHall;
use Tests\Support\SebEnvelope;

/**
 * A sitting sealed to an identity: the envelope the hall writes, the seat that opens it, and the desk that
 * refuses an identity no client could use.
 *
 * The recipe is the shipped Windows reader's, so it is judged against a reader written from that source rather
 * than against the service that writes it: `SebEnvelope` opens the archive, the hash cell and the RNCryptor block
 * on its own, and the private key stays in this test, exactly where it stays on an exam machine.
 */
final class SebEncryptionTest extends AssessmentCase
{
    use BuildsStrictHall;

    /** A build this sitting permits, so the gate is armed the way a hall arms it. */
    private const PERMITTED = '81aad4ab9dfd447cc479e6a4a7c9a544e2cafc7f3adeb68b2a21efad68eca4dc';

    public function test_a_sealed_sitting_hands_out_a_file_only_the_seat_key_opens(): void
    {
        $identity = SebEnvelope::identity();
        $exam = $this->sealed($identity['certificate']);
        $bytes = $this->file($exam);
        $written = SebConfig::document(Examination::findOrFail($exam->id));

        $this->assertSame(SebEnvelope::SEAL, SebEnvelope::prefix($bytes));
        $this->assertStringNotContainsString('<plist', $bytes, 'The settings are not readable in the bytes a candidate downloads.');
        $this->assertStringNotContainsString('browserViewMode', gzdecode($bytes) ?: '', 'Not even through the outer archive does a switch show.');
        $this->assertSame($written, SebEnvelope::document($bytes, $identity['privateKey']), 'Opened with the seat key, the file says exactly what the sitting\'s policy says.');
    }

    public function test_the_envelope_names_the_identity_and_carries_the_key_as_a_client_reads_it(): void
    {
        $identity = SebEnvelope::identity();
        $seal = SebEnvelope::read($this->file($this->sealed($identity['certificate'])));

        $this->assertSame(SebEnvelope::fingerprint($identity['certificate']), $seal['hash'], 'The 20 bytes are the SHA-1 of the certificate RSA key, which is how a client picks the identity to open with.');
        $this->assertSame(20, strlen($seal['hash']));
        $this->assertSame(256, $seal['keyLength'], 'A 2048-bit RSA block carries one 32-byte key as 256 bytes, counted in a little-endian cell.');
        $this->assertSame($seal['keyLength'], strlen($seal['wrapped']));
        $this->assertSame("\x02\x01", $seal['header'], 'RNCryptor version 2 with the password option — the form the shipped client writes.');
    }

    public function test_each_download_draws_a_fresh_key_and_still_says_the_same_thing(): void
    {
        $identity = SebEnvelope::identity();
        $exam = $this->sealed($identity['certificate']);
        $written = SebConfig::document(Examination::findOrFail($exam->id));
        $first = $this->file($exam);
        $second = $this->file($exam);

        $this->assertNotSame($first, $second, 'A fresh key and fresh salts are drawn per file, so two downloads of one sitting are not the same bytes.');

        foreach ([$first, $second] as $bytes) {
            $this->assertSame($written, SebEnvelope::document($bytes, $identity['privateKey']));
        }
    }

    /**
     * A seat that holds no matching key gets nothing back.
     *
     * Which check speaks first depends on the bytes: a foreign key usually fails RSA unpadding, and when a block
     * of the right size survives it, the envelope's HMAC over the settings does not. Both roads end at the same
     * claim, so that is what is pinned — no settings come out of a file this seat cannot open.
     */
    public function test_a_seat_without_the_matching_key_reads_nothing_out_of_the_file(): void
    {
        $bytes = $this->file($this->sealed(SebEnvelope::identity()['certificate']));
        $stranger = SebEnvelope::identity();

        $this->expectException(RuntimeException::class);

        SebEnvelope::document($bytes, $stranger['privateKey']);
    }

    /**
     * An identity is judged before it is stored, and an empty box is an answer rather than a mistake.
     *
     * A seal nobody can open is worse than a plain file, so garbage never reaches the policy: the desk refuses
     * it, and a sitting that somehow holds it is served plain rather than failing at the download.
     */
    public function test_the_desk_refuses_an_identity_it_could_not_seal_to(): void
    {
        $exam = $this->strictSitting(['require_seb' => 1, 'seb_keys' => [self::PERMITTED]]);
        $privateKey = SebEnvelope::identity()['privateKey'];

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_certificate' => '-----BEGIN CERTIFICATE----- not a key -----END CERTIFICATE-----'])
            ->assertSessionHasErrors('seb_certificate');
        $this->assertNull($exam->fresh()->lockdown()['seb_certificate'], 'A paste that is not an identity is refused, never stored as one.');

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_certificate' => $privateKey])->assertSessionHasErrors([
            'seb_certificate' => 'Paste the whole certificate, from its BEGIN CERTIFICATE line to its END CERTIFICATE line. The private key does not belong here — SEB needs only the public half.',
        ]);
        $this->assertNull($exam->fresh()->lockdown()['seb_certificate']);

        $this->assertSame(SebEnvelope::PLAIN, SebEnvelope::prefix($this->file($exam)), 'A sitting with no identity is served plain, which is the answer a hall without certificates needs.');
    }

    /**
     * The whole PEM travels to the desk and back, because a panel seeded with nothing would clear a seal beside
     * an unrelated save. An empty box is still a deliberate answer, and it lifts the seal.
     */
    public function test_the_desk_writes_back_the_identity_it_was_handed(): void
    {
        $identity = SebEnvelope::identity();
        $exam = $this->sealed($identity['certificate']);
        $held = $exam->fresh()->lockdown()['seb_certificate'];
        $desk = $this->page($this->marker, route('assessment.integrity', $exam));

        $this->assertSame(trim($identity['certificate']), $held, 'The policy stores the PEM as one block, so the line endings a paste carried do not survive into it.');
        $this->assertSame($held, $desk['seb']['certificate'], 'The desk shows the identity the sitting holds, not a note that one exists.');

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', [
            'seb_keys' => $desk['seb']['keys'],
            'seb_certificate' => $desk['seb']['certificate'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($held, $exam->fresh()->lockdown()['seb_certificate'], 'Reading the desk out and posting it back is not a change.');

        $this->conditions($exam, ['prevent_print' => 1]);
        $this->assertSame($held, $exam->fresh()->lockdown()['seb_certificate'], 'A save that never carried the field leaves the seal alone.');

        $this->conditions($exam, ['seb_certificate' => '']);
        $this->assertNull($exam->fresh()->lockdown()['seb_certificate']);
        $this->assertSame(SebEnvelope::PLAIN, SebEnvelope::prefix($this->file($exam)), 'An empty box is an answer: the sitting falls back to the plain file.');
    }

    public function test_the_identity_reaches_the_desk_and_never_the_candidate(): void
    {
        $identity = SebEnvelope::identity();
        $exam = $this->strictSitting();
        $this->conditions($exam, ['seb_certificate' => $identity['certificate']]);
        $this->accept($exam);
        $attempt = $this->open($exam);
        $paper = (string) json_encode($this->page($this->candidate(), '/attempts/'.$attempt->id), JSON_THROW_ON_ERROR);

        $this->assertSame(trim($identity['certificate']), $this->page($this->marker, route('assessment.integrity', $exam))['seb']['certificate'], 'The invigilator reads the identity the file is sealed to, even once the sitting is fixed.');
        $this->assertStringNotContainsString('seb_certificate', $paper);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $paper, 'A paper that named the identity would invite the private half to be asked for beside it.');
        $this->assertStringNotContainsString('PRIVATE KEY', $paper, 'Nothing about the seat\'s own key reaches a page the seat loads.');
    }

    public function test_sealing_a_sitting_asks_the_candidate_to_accept_it_again(): void
    {
        $exam = $this->strictSitting();
        $plain = ExamIntegrity::fingerprint($exam->lockdown());
        $this->accept($exam);
        $this->conditions($exam, ['seb_certificate' => SebEnvelope::identity()['certificate']]);

        $this->assertNotSame($plain, ExamIntegrity::fingerprint($exam->fresh()->lockdown()), 'The seal belongs to the conditions on record, so it moves the fingerprint a candidate accepted.');
        $this->start($exam)->assertSessionHasErrors(['form' => self::HALL_REFUSAL]);
        $this->assertSame(0, ExaminationAttempt::count(), 'An acceptance of the plain rules does not cover sealed ones.');

        $this->accept($exam);
        $this->start($exam)->assertRedirect();
        $this->assertSame(1, ExaminationAttempt::count());
    }

    /** A sitting behind the SEB gate whose file is sealed to one identity. */
    private function sealed(string $certificate): Examination
    {
        $exam = $this->strictSitting(['require_seb' => 1, 'seb_keys' => [self::PERMITTED]]);
        $this->conditions($exam, ['seb_certificate' => $certificate]);

        return $exam;
    }

    /** The bytes the candidate door hands out for this sitting as its policy stands now. */
    private function file(Examination $exam): string
    {
        return (string) $this->as($this->candidate())->get(route('assessment.seb.config', $exam))
            ->assertOk()
            ->getContent();
    }
}
