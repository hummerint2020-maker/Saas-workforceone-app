<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Pdf\Utf8;

/** The PDF code's UTF-8 conversions without mbstring give what mbstring gives (Plugin Check, 3.31.187). */
final class Utf8Test extends TestCase
{
    private const TEXT = ['A', 'é', 'ع', 'لا', 'محمد أحمد', '٣١', '€', '😀', "Mixed عربي 123 😀"];

    public function testOrdWithoutMbstringMatches(): void
    {
        foreach (self::TEXT as $t) foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $this->assertSame(Utf8::ord($ch, true), Utf8::ord($ch, false), $ch);
        }
        $this->assertSame(0x0639, Utf8::ord('ع', false));
        $this->assertSame(0x1F600, Utf8::ord('😀', false));
        $this->assertSame(0, Utf8::ord('', false));
    }

    public function testChrWithoutMbstringMatches(): void
    {
        foreach ([0x41, 0xE9, 0x0627, 0xFEFB, 0x20AC, 0x1F600, 0x7F, 0x80, 0x7FF, 0x800, 0xFFFF, 0x10000] as $c) {
            $this->assertSame(Utf8::chr($c, true), Utf8::chr($c, false), dechex($c));
        }
    }

    public function testUtf16WithoutMbstringMatches(): void
    {
        foreach (self::TEXT as $t) $this->assertSame(bin2hex(Utf8::toUtf16be($t, true)), bin2hex(Utf8::toUtf16be($t, false)), $t);
        $this->assertSame('d83dde00', bin2hex(Utf8::toUtf16be('😀', false)), 'a surrogate pair above U+FFFF');
    }
}
