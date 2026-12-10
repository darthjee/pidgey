<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Email\Message;
use Pidgey\Http\FieldRules;
use Pidgey\Http\HttpException;
use Pidgey\Http\MessageRules;
use Pidgey\Http\ValidationFailedException;

#[CoversClass(MessageRules::class)]
#[UsesClass(FieldRules::class)]
#[UsesClass(Message::class)]
#[UsesClass(ValidationFailedException::class)]
#[UsesClass(HttpException::class)]
final class MessageRulesTest extends TestCase
{
    private const BAD_SLUG = 'integration must contain only lowercase letters, digits and hyphens';

    public function testBuildsTheMessageFromAFullBody(): void
    {
        $message = MessageRules::forSend([
            'to' => ' user@example.com ',
            'subject' => ' Hello ',
            'text' => 'Hi!',
            'html' => '<p>Hi!</p>',
            'extra' => 1,
        ]);

        $this->assertEquals(new Message('user@example.com', ' Hello ', 'Hi!', '<p>Hi!</p>'), $message);
    }

    public function testATextOnlyBodyIsAccepted(): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'text' => 'Hi']);

        $this->assertEquals(new Message('a@b.co', 's', 'Hi', null), $message);
    }

    public function testAnHtmlOnlyBodyIsAccepted(): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'html' => '<p>Hi</p>', 'text' => null]);

        $this->assertEquals(new Message('a@b.co', 's', null, '<p>Hi</p>'), $message);
    }

    public function testAnEmptyTextIsTreatedAsNotSentWhenHtmlIsGiven(): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'text' => '', 'html' => '<p>x</p>']);

        $this->assertEquals(new Message('a@b.co', 's', null, '<p>x</p>'), $message);
    }

    public function testAnAbsentIntegrationIsNull(): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'text' => 'x']);

        $this->assertNull($message->integration);
    }

    public function testANullIntegrationIsNull(): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'text' => 'x', 'integration' => null]);

        $this->assertNull($message->integration);
    }

    #[DataProvider('validIntegrations')]
    public function testKeepsAValidIntegration(string $slug): void
    {
        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => 's', 'text' => 'x', 'integration' => $slug]);

        $this->assertSame($slug, $message->integration);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validIntegrations(): array
    {
        return [
            'a word' => ['billing'],
            'digits and hyphens' => ['-billing-2-'],
            'exactly 64 characters' => [str_repeat('a', 64)],
        ];
    }

    public function testAcceptsASubjectOfExactly255MultibyteCharacters(): void
    {
        $subject = str_repeat('é', 255);

        $message = MessageRules::forSend(['to' => 'a@b.co', 'subject' => $subject, 'text' => 'x']);

        $this->assertSame($subject, $message->subject);
    }

    public function testRejectsASubjectOf256Characters(): void
    {
        $this->assertSame(
            ['subject must be shorter than or equal to 255 characters'],
            $this->detailsOf(['to' => 'a@b.co', 'subject' => str_repeat('é', 256), 'text' => 'x']),
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $details
     */
    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidBodies(array $body, array $details): void
    {
        $this->assertSame($details, $this->detailsOf($body));
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidBodies(): array
    {
        $valid = ['to' => 'a@b.co', 'subject' => 's', 'text' => 'x'];

        return [
            'missing to' => [['to' => null] + $valid, ['to should not be empty']],
            'blank to' => [['to' => '  '] + $valid, ['to should not be empty']],
            'to not a string' => [['to' => 5] + $valid, ['to must be a string']],
            'invalid to' => [['to' => 'not-an-email'] + $valid, ['to must be an email']],
            'non-ascii local part' => [['to' => 'josé@example.com'] + $valid, ['to must be an email']],
            'idn domain' => [['to' => 'user@exämple.com'] + $valid, ['to must be an email']],
            'to with a line break' => [
                ['to' => "a@b.co\r\nBcc: x@y.zz"] + $valid,
                ['to must be an email', 'to must not contain line breaks'],
            ],
            'to too long' => [
                ['to' => 'a@' . implode('.', array_fill(0, 4, str_repeat('b', 62))) . '.com'] + $valid,
                ['to must be an email', 'to must be shorter than or equal to 255 characters'],
            ],
            'missing subject' => [['subject' => null] + $valid, ['subject should not be empty']],
            'empty subject' => [['subject' => ''] + $valid, ['subject should not be empty']],
            'subject not a string' => [['subject' => ['x']] + $valid, ['subject must be a string']],
            'subject with LF' => [['subject' => "a\nb"] + $valid, ['subject must not contain control characters']],
            'subject with CR' => [['subject' => "a\rb"] + $valid, ['subject must not contain control characters']],
            'subject with TAB' => [['subject' => "a\tb"] + $valid, ['subject must not contain control characters']],
            'subject with DEL' => [['subject' => "a\x7Fb"] + $valid, ['subject must not contain control characters']],
            'neither text nor html' => [['text' => null] + $valid, ['text or html is required']],
            'both empty' => [['text' => '', 'html' => ''] + $valid, ['text or html is required']],
            'text not a string' => [['text' => 5] + $valid, ['text must be a string']],
            'html not a string' => [['html' => []] + $valid, ['html must be a string']],
            'empty integration' => [['integration' => ''] + $valid, ['integration should not be empty']],
            'integration as a number' => [['integration' => 123] + $valid, ['integration must be a string']],
            'integration as a boolean' => [['integration' => true] + $valid, ['integration must be a string']],
            'integration as an array' => [['integration' => []] + $valid, ['integration must be a string']],
            'integration of 65 characters' => [
                ['integration' => str_repeat('a', 65)] + $valid,
                ['integration must be shorter than or equal to 64 characters'],
            ],
            'integration in upper case' => [['integration' => 'Billing'] + $valid, [self::BAD_SLUG]],
            'integration with a space' => [['integration' => 'bill ing'] + $valid, [self::BAD_SLUG]],
            'integration with a trailing LF' => [['integration' => "billing\n"] + $valid, [self::BAD_SLUG]],
            'integration with an underscore' => [['integration' => 'bil_ling'] + $valid, [self::BAD_SLUG]],
            'integration is not trimmed' => [['integration' => ' billing'] + $valid, [self::BAD_SLUG]],
            'integration comes after the body rule' => [
                ['text' => null, 'integration' => 'Billing'] + $valid,
                ['text or html is required', self::BAD_SLUG],
            ],
            'everything wrong' => [
                [],
                ['to should not be empty', 'subject should not be empty', 'text or html is required'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function detailsOf(array $body): array
    {
        try {
            MessageRules::forSend($body);
        } catch (ValidationFailedException $error) {
            return $error->details();
        }

        $this->fail('Expected a ValidationFailedException');
    }
}
