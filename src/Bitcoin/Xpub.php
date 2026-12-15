<?php

namespace Coinvoy\Laravel\Bitcoin;

use InvalidArgumentException;

/**
 * A merchant's extended public key (xpub / ypub / zpub, tpub / upub / vpub, or an output
 * descriptor such as "wpkh([fp/84h/0h/0h]xpub…/0/*)"). It can derive the wallet's receive
 * addresses (m/…/0/i) but can never spend: no private key is ever involved.
 *
 * Address types: p2wpkh (bc1q…), p2tr (bc1p…), p2sh-p2wpkh (3…) and p2pkh (1…).
 */
final class Xpub
{
    public const TYPES = [
        'p2wpkh' => 'Native SegWit (bc1q…)',
        'p2tr' => 'Taproot (bc1p…)',
        'p2sh-p2wpkh' => 'Nested SegWit (3…)',
        'p2pkh' => 'Legacy (1…)',
    ];

    public const NETWORKS = ['mainnet', 'testnet', 'signet', 'regtest'];

    /** version bytes => [main|test, implied address type] */
    private const VERSIONS = [
        '0488b21e' => ['main', null],
        '049d7cb2' => ['main', 'p2sh-p2wpkh'],
        '04b24746' => ['main', 'p2wpkh'],
        '043587cf' => ['test', null],
        '044a5262' => ['test', 'p2sh-p2wpkh'],
        '045f1c76' => ['test', 'p2wpkh'],
    ];

    private ?array $receive = null;

    private function __construct(
        public readonly string $text,
        public readonly string $net,
        public readonly string $type,
        public readonly int $depth,
        private readonly string $chainCode,
        private readonly string $publicKey,
    ) {}

    /**
     * @param  string|null  $type  address type for plain xpub/tpub keys (zpub, ypub and descriptors say it themselves)
     *
     * @throws InvalidArgumentException with a message fit to show the merchant
     */
    public static function parse(string $input, ?string $type = null): self
    {
        $input = trim(preg_replace('/\s+/', '', $input));
        if ($input === '') {
            throw new InvalidArgumentException('Paste your wallet’s extended public key (xpub, ypub or zpub).');
        }
        if (preg_match('/\b[xyztuv]prv[1-9A-HJ-NP-Za-km-z]{20,}/', $input)) {
            throw new InvalidArgumentException('This is a PRIVATE key (…prv). Never share it with anyone. Paste the public key (xpub, ypub or zpub) instead.');
        }

        $fromDescriptor = null;
        if (str_contains($input, '(')) {
            if (! preg_match('/^(?<wrap>pkh|wpkh|sh\(wpkh|tr)\((?:\[[0-9a-fA-F]{8}(?:\/\d+[\'hH]?)*\])?(?<key>[1-9A-HJ-NP-Za-km-z]{100,120})(?<path>(?:\/[0-9<>;*\'hH]+)*)\)\)?(?:#[a-z0-9]{8})?$/', $input, $m)) {
                throw new InvalidArgumentException('This descriptor is not supported. Use a single-signature wpkh(…), tr(…), sh(wpkh(…)) or pkh(…) descriptor, or paste just the xpub.');
            }
            if (! in_array($m['path'], ['', '/0/*', '/<0;1>/*'], true)) {
                throw new InvalidArgumentException('Use the account key: the descriptor should end in /0/* or /<0;1>/*.');
            }
            $fromDescriptor = ['pkh' => 'p2pkh', 'wpkh' => 'p2wpkh', 'sh(wpkh' => 'p2sh-p2wpkh', 'tr' => 'p2tr'][$m['wrap']];
            $input = $m['key'];
        }

        try {
            $raw = Encoding::base58CheckDecode($input);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException('This is not a valid extended public key. '.$e->getMessage());
        }
        if (strlen($raw) !== 78) {
            throw new InvalidArgumentException('This is not an extended public key (wrong length). Look for “xpub”, “ypub” or “zpub” in your wallet’s account details.');
        }
        $version = bin2hex(substr($raw, 0, 4));
        if (! isset(self::VERSIONS[$version])) {
            throw new InvalidArgumentException('Unsupported key type. Use a single-signature xpub, ypub or zpub (multisig Ypub/Zpub keys are not supported).');
        }
        [$net, $implied] = self::VERSIONS[$version];

        $resolved = $fromDescriptor ?? $implied ?? $type ?? 'p2wpkh';
        if (! isset(self::TYPES[$resolved])) {
            throw new InvalidArgumentException('Unknown address type.');
        }

        $publicKey = substr($raw, 45, 33);
        try {
            Secp256k1::decompress($publicKey);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('This key is damaged: its public key is not valid.');
        }

        return new self($input, $net, $resolved, ord($raw[4]), substr($raw, 13, 32), $publicKey);
    }

    /** Short, stable id for this key and address type (not secret, safe to show). */
    public function id(): string
    {
        return substr(hash('sha256', $this->type.'|'.$this->chainCode.$this->publicKey), 0, 16);
    }

    public function fitsNetwork(string $network): bool
    {
        return ($network === 'mainnet') === ($this->net === 'main');
    }

    /** Receive address number $index (path …/0/$index). */
    public function address(int $index, string $network = 'mainnet'): string
    {
        if (! $this->fitsNetwork($network)) {
            throw new InvalidArgumentException($this->net === 'main'
                ? 'This is a mainnet key but the gateway runs Bitcoin '.$network.'. Use a tpub/vpub key.'
                : 'This is a test-network key (tpub/vpub) but the gateway runs Bitcoin mainnet.');
        }
        $this->receive ??= self::ckd($this->chainCode, $this->publicKey, 0);
        [, $key] = self::ckd($this->receive[0], $this->receive[1], $index);

        return self::encode($key, $this->type, $network);
    }

    /** BIP32 public child derivation: returns [chain code, compressed public key]. */
    private static function ckd(string $chainCode, string $publicKey, int $index): array
    {
        if ($index < 0 || $index >= 0x80000000) {
            throw new InvalidArgumentException('Index out of range.');
        }
        $i = hash_hmac('sha512', $publicKey.pack('N', $index), $chainCode, true);
        $il = Secp256k1::int(substr($i, 0, 32));
        if (gmp_cmp($il, Secp256k1::order()) >= 0) {
            throw new InvalidArgumentException('Invalid child key; use the next index.');
        }
        $point = Secp256k1::add(Secp256k1::mul($il), Secp256k1::decompress($publicKey));
        if ($point === null) {
            throw new InvalidArgumentException('Invalid child key; use the next index.');
        }

        return [substr($i, 32), Secp256k1::compress($point)];
    }

    public static function encode(string $publicKey, string $type, string $network): string
    {
        [$p2pkh, $p2sh, $hrp] = match ($network) {
            'mainnet' => ["\x00", "\x05", 'bc'],
            'regtest' => ["\x6f", "\xc4", 'bcrt'],
            default => ["\x6f", "\xc4", 'tb'],
        };

        return match ($type) {
            'p2pkh' => Encoding::base58CheckEncode($p2pkh.Encoding::hash160($publicKey)),
            'p2sh-p2wpkh' => Encoding::base58CheckEncode($p2sh.Encoding::hash160("\x00\x14".Encoding::hash160($publicKey))),
            'p2wpkh' => Encoding::segwitAddress($hrp, 0, Encoding::hash160($publicKey)),
            'p2tr' => Encoding::segwitAddress($hrp, 1, self::taprootOutputKey($publicKey)),
        };
    }

    /** BIP86: key-path-only Taproot output key, Q = P + H_TapTweak(x(P))·G. */
    private static function taprootOutputKey(string $publicKey): string
    {
        $internal = Secp256k1::liftX(Secp256k1::int(substr($publicKey, 1)));
        $x = Secp256k1::bytes($internal[0]);
        $tweak = Secp256k1::int(Encoding::taggedHash('TapTweak', $x));
        $q = Secp256k1::add($internal, Secp256k1::mul($tweak));

        return Secp256k1::bytes($q[0]);
    }

    /** Is this a valid address for the network (any of the four types)? */
    public static function isAddress(string $address, string $network = 'mainnet'): bool
    {
        $hrp = match ($network) {
            'mainnet' => 'bc',
            'regtest' => 'bcrt',
            default => 'tb',
        };
        if (($segwit = Encoding::segwitDecode($hrp, $address)) !== null) {
            return ($segwit['version'] === 0 && in_array(strlen($segwit['program']), [20, 32], true))
                || ($segwit['version'] === 1 && strlen($segwit['program']) === 32);
        }
        try {
            $raw = Encoding::base58CheckDecode($address);
        } catch (InvalidArgumentException) {
            return false;
        }

        return strlen($raw) === 21 && in_array($raw[0], $network === 'mainnet' ? ["\x00", "\x05"] : ["\x6f", "\xc4"], true);
    }
}
