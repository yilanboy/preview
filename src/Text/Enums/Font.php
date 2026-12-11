<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text\Enums;

use Yilanboy\Preview\Text\FontStorage;

enum Font: string
{
    case Inter = 'inter.ttf';
    case InterMedium = 'inter-medium.ttf';
    case Roboto = 'roboto.ttf';
    case RobotoMedium = 'roboto-medium.ttf';
    case JetBrainsMono = 'jetbrains-mono.ttf';
    case JetBrainsMonoMedium = 'jetbrains-mono-medium.ttf';
    case NotoSans = 'noto-sans.ttf';
    case NotoSansMedium = 'noto-sans-medium.ttf';
    case NotoSansSC = 'noto-sans-sc.ttf';
    case NotoSansSCMedium = 'noto-sans-sc-medium.ttf';
    case NotoSansTC = 'noto-sans-tc.ttf';
    case NotoSansTCMedium = 'noto-sans-tc-medium.ttf';
    case NotoSansJP = 'noto-sans-jp.ttf';
    case NotoSansJPMedium = 'noto-sans-jp-medium.ttf';

    public function path(): string
    {
        return FontStorage::resolve($this);
    }

    /**
     * SHA-256 of the file in fonts/ at the release tag FontStorage downloads from.
     * Update together with that tag whenever a font file changes.
     */
    public function sha256(): string
    {
        return match ($this) {
            self::Inter => 'd2a4911506ea4e124a47ca044e5e79f671ddf8f1a55f1ab9a56c58d088124b63',
            self::InterMedium => 'fa6b009d7b921ccd070b8d039da23b5663e1a87600a179c0512c347565998ac5',
            self::Roboto => '15256405ecb0d880678833a582760efad538ab2932318b52c8105b267d159459',
            self::RobotoMedium => '79343dc641a2e8d48a703a4667b71fc8dc6565cc8ce47dfc34fc52c12aadbf38',
            self::JetBrainsMono => 'b6b1ff4ddefe36d7f2a6174e1d001cab374e594519ee9049af028d577b64c5f5',
            self::JetBrainsMonoMedium => '23d57b8a635d023c3717a9c7ac1721199d0f8c6fe4b06d4d5ba3af2170fcbaa2',
            self::NotoSans => 'fe8c022f48d8dd29f17b744d16f9346f4357e16f7d4f7be58b000ae7c291b614',
            self::NotoSansMedium => '8c1dc004996029f804283dd398ca2a05d4d33ebcba5c0d25ea13fd2026572279',
            self::NotoSansSC => 'd45f67f0a7c0ca3f256950777ce6a61cc7ce5f9696d02900cbbaac25f8aa7d16',
            self::NotoSansSCMedium => 'b30853d205f3ecdde938b1488c735ee15a2e870d31331b992fdc53971e23ec4a',
            self::NotoSansTC => 'f78e4152bf5364f8b7f503bd339a18f3eca55300587e105e5fe5e267acd125f4',
            self::NotoSansTCMedium => 'cb08ecfb12a590f0d9288a7eeb568a40b31b914b62f4719bfb2cc5f7614955c9',
            self::NotoSansJP => 'd930d5d52d15231c283089760f84584272ad5e37e14607ba0d19c798e7a9caec',
            self::NotoSansJPMedium => '7b8bbb543db880657eca298118e701a09fadeaac3e417a5012040ec98336d9c2',
        };
    }
}
