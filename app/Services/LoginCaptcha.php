<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LoginCaptcha
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const CODE_LENGTH = 6;

    /** @return array{id: string, image: string} */
    public function issue(Session $session): array
    {
        abort_unless(extension_loaded('gd'), 503, 'Gambar CAPTCHA tidak dapat dibuat. Hubungi administrator.');

        $id = Str::random(32);
        $code = $this->generateCode();
        $image = $this->renderImage($code);
        Cache::put($this->key($session, $id), $this->digest($code), now()->addMinutes(5));

        return ['id' => $id, 'image' => $image];
    }

    public function verify(Session $session, string $id, string $answer): bool
    {
        $key = $this->key($session, $id);
        $expected = Cache::lock($key.':verify', 5)->get(fn (): mixed => Cache::pull($key));

        return is_string($expected) && hash_equals($expected, $this->digest(Str::upper(trim($answer))));
    }

    protected function generateCode(): string
    {
        $code = '';
        for ($index = 0; $index < self::CODE_LENGTH; $index++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    private function key(Session $session, string $id): string
    {
        return 'login-captcha:'.hash('sha256', $session->getId().'|'.$id);
    }

    private function digest(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function renderImage(string $code): string
    {
        $width = 240;
        $height = 72;
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 236, 244, 252));

        for ($index = 0; $index < 8; $index++) {
            $line = imagecolorallocate($image, random_int(145, 195), random_int(172, 210), random_int(193, 224));
            imageline($image, 0, random_int(0, $height - 1), $width - 1, random_int(0, $height - 1), $line);
        }

        foreach (str_split($code) as $index => $letter) {
            $glyph = imagecreatetruecolor(13, 19);
            imagealphablending($glyph, false);
            imagesavealpha($glyph, true);
            $transparent = imagecolorallocatealpha($glyph, 0, 0, 0, 127);
            imagefill($glyph, 0, 0, $transparent);
            $ink = imagecolorallocate($glyph, random_int(10, 40), random_int(36, 75), random_int(68, 110));
            imagestring($glyph, 5, 2, 2, $letter, $ink);
            $rotated = imagerotate($glyph, random_int(-16, 16), $transparent);

            imagecopyresampled($image, $rotated, 11 + $index * 36, random_int(5, 14), 0, 0, 37, 52, imagesx($rotated), imagesy($rotated));
        }

        $speckle = imagecolorallocatealpha($image, 72, 104, 140, 70);
        for ($index = 0; $index < 260; $index++) {
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $speckle);
        }

        ob_start();

        try {
            imagepng($image);

            return 'data:image/png;base64,'.base64_encode((string) ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }
}
