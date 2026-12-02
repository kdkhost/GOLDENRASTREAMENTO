<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Regras e execução dos campos de envio do painel (config/envios.php).
 *
 * O partial de upload e o endpoint consomem a mesma regra: a dica que o
 * operador lê dentro do campo — formatos, tamanho máximo, dimensão
 * recomendada — é o que o servidor valida, sem cópia à mão.
 */
class Envio
{
    /** Extensões aceitas → MIME real verificado no arquivo. */
    private const MIME = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'pdf' => 'application/pdf',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function campos(): array
    {
        return config('envios', []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function regra(string $campo): array
    {
        $regra = config("envios.{$campo}");

        if (! is_array($regra)) {
            throw new RuntimeException("Campo de envio desconhecido: {$campo}.");
        }

        return $regra;
    }

    /** Valor do atributo accept do <input type=file>. */
    public static function accept(string $campo): string
    {
        $lista = self::mimesDeConteudo($campo);
        $formatos = self::regra($campo)['formatos'];

        if (in_array('ico', $formatos, true)) {
            $lista[] = 'image/vnd.microsoft.icon';
            $lista[] = '.ico';
        }

        if (in_array('svg', $formatos, true)) {
            $lista[] = '.svg';
        }

        return implode(',', array_values(array_unique($lista)));
    }

    /** MIME esperados no conteúdo do arquivo, derivados dos formatos do campo. */
    public static function mimesDeConteudo(string $campo): array
    {
        $mapa = array_map(
            fn (string $ext) => self::MIME[$ext] ?? null,
            self::regra($campo)['formatos']
        );

        if (in_array(null, $mapa, true)) {
            throw new RuntimeException("Um formato do campo {$campo} não tem MIME em Envio::\$MIME.");
        }

        return array_values(array_unique($mapa));
    }

    /** A linha de orientação do campo: formatos, limite e dimensão. */
    public static function dica(string $campo): string
    {
        $r = self::regra($campo);
        $partes = [
            implode(' / ', array_map(fn (string $e) => strtoupper($e), $r['formatos'])),
            'até '.self::textoTamanho($r['max_mb'] * 1024 * 1024),
        ];

        if (! empty($r['dimensao'])) {
            $partes[] = 'ideal '.$r['dimensao'].(! empty($r['proporcao']) ? " ({$r['proporcao']})" : '');
        }

        return implode(' · ', $partes);
    }

    public static function maxBytes(string $campo): int
    {
        return (int) (self::regra($campo)['max_mb'] * 1024 * 1024);
    }

    /**
     * Grava o arquivo na pasta da regra e devolve o descritor que o campo usa
     * para desenhar o preview e o rodapé "carregado em 0,8 s · 342 KB".
     *
     * O nome no disco parte do nome original (slug + sufixo aleatório), porque o
     * caminho é o que sobra depois: é por ele que o documento é reconhecido na
     * tela meses depois, e hash puro não diz nada.
     *
     * @return array<string, mixed>
     */
    public static function guardar(UploadedFile $arquivo, string $campo): array
    {
        $r = self::regra($campo);
        $extensao = self::extensaoLiberada($arquivo, $campo);
        $base = Str::slug(pathinfo($arquivo->getClientOriginalName(), PATHINFO_FILENAME));
        $base = $base === '' ? $r['tipo'] : Str::limit($base, 60, '');
        $nomeArquivo = $base.'-'.Str::random(8).'.'.$extensao;

        if ($extensao === 'svg') {
            $caminho = trim($r['pasta'], '/').'/'.$nomeArquivo;
            $svgLimpo = self::sanitizarSvg((string) @file_get_contents($arquivo->getRealPath()));
            if ($svgLimpo === '') {
                throw ValidationException::withMessages([
                    'arquivo' => 'O arquivo SVG enviado é inválido ou contém conteúdo não permitido.',
                ]);
            }
            Storage::disk('public')->put($caminho, $svgLimpo);
        } else {
            $caminho = $arquivo->storeAs(
                $r['pasta'],
                $nomeArquivo,
                'public'
            );
        }

        return self::descritor($caminho, $campo, $arquivo->getClientOriginalName());
    }

    /**
     * A extensão que vai para o disco é a do conteúdo do arquivo, e ela precisa estar
     * entre os formatos que o campo aceita: um script PHP batizado de foto.jpg é
     * recusado em vez de virar arquivo executável dentro de public/storage.
     */
    private static function extensaoLiberada(UploadedFile $arquivo, string $campo): string
    {
        $formatos = self::regra($campo)['formatos'];
        $extensao = strtolower($arquivo->extension() ?: '');
        $extOriginal = strtolower((string) $arquivo->getClientOriginalExtension());

        if (in_array('svg', $formatos, true) && $extOriginal === 'svg' && in_array($extensao, ['svg', 'txt', 'xml', 'html', 'xhtml', 'bin', ''], true)) {
            $bruto = (string) @file_get_contents($arquivo->getRealPath());
            if ($bruto !== '' && ! str_contains($bruto, '<?php') && ! str_contains($bruto, '<?=') && self::sanitizarSvg($bruto) !== '') {
                return 'svg';
            }
        }

        if (in_array('ico', $formatos, true) && $extensao !== 'ico' && $extOriginal === 'ico') {
            $cabecalho = (string) @file_get_contents($arquivo->getRealPath(), false, null, 0, 4);
            if ($cabecalho === "\x00\x00\x01\x00" || $cabecalho === "\x00\x00\x02\x00") {
                return 'ico';
            }
        }

        if (! in_array($extensao, $formatos, true)) {
            throw ValidationException::withMessages([
                'arquivo' => 'O conteúdo do arquivo não corresponde aos formatos aceitos: '
                    .implode(', ', array_map(fn (string $e) => strtoupper($e), $formatos)).'.',
            ]);
        }

        return $extensao;
    }

    /** Remove scripts, foreignObject e atributos inline perigosos de SVGs enviados pelo painel. */
    private static function sanitizarSvg(string $conteudo): string
    {
        $limpo = trim($conteudo);
        if ($limpo === '' || stripos($limpo, '<svg') === false || str_contains($limpo, '<?php') || str_contains($limpo, '<?=')) {
            return '';
        }

        $limpo = (string) preg_replace('#<\?(?:php|=).*?\?>#is', '', $limpo);
        $limpo = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $limpo);
        $limpo = (string) preg_replace('#<foreignObject\b[^>]*>.*?</foreignObject>#is', '', $limpo);
        $limpo = (string) preg_replace('#<(?:iframe|object|embed)\b[^>]*>.*?</(?:iframe|object|embed)>#is', '', $limpo);
        $limpo = (string) preg_replace('#<(?:script|iframe|object|embed|foreignObject)\b[^>]*/>#is', '', $limpo);
        $limpo = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $limpo);
        $limpo = (string) preg_replace('/\b(?:href|xlink:href|src)\s*=\s*(?:"\s*(?:javascript|data\s*:\s*text\/html)[^"]*"|\'\s*(?:javascript|data\s*:\s*text\/html)[^\']*\')/i', '', $limpo);

        return stripos($limpo, '<svg') !== false ? $limpo : '';
    }

    /**
     * Descritor de um arquivo que já está no disco — serve tanto ao preview
     * recém-enviado quanto ao que a página recarrega depois de salvar.
     *
     * @return array<string, mixed>
     */
    public static function descritor(string $caminho, string $campo, ?string $nome = null): array
    {
        $r = self::regra($campo);
        $ehUrlExterna = Str::startsWith($caminho, ['http://', 'https://']);
        $ehAssetPublico = Str::startsWith($caminho, 'img/');

        if ($ehUrlExterna) {
            $absoluto = null;
            $url = $caminho;
        } elseif ($ehAssetPublico) {
            $absoluto = public_path($caminho);
            $url = asset($caminho);
        } else {
            $absoluto = Storage::disk('public')->path($caminho);
            $url = asset('storage/'.$caminho);
        }

        $bytes = $absoluto && is_file($absoluto) ? (int) filesize($absoluto) : 0;
        $extensaoArquivo = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
        $dimensoes = $r['tipo'] === 'imagem' && $absoluto && is_file($absoluto) ? @getimagesize($absoluto) : false;
        if (! $dimensoes && $extensaoArquivo === 'svg' && $absoluto && is_file($absoluto)) {
            $dimensoes = self::dimensoesSvg($absoluto);
        }

        return [
            'campo' => $campo,
            'tipo' => $r['tipo'],
            'caminho' => $caminho,
            'url' => $url,
            'nome' => $nome ?: basename($caminho),
            'bytes' => $bytes,
            'bytes_texto' => self::textoTamanho($bytes),
            'extensao' => $extensaoArquivo,
            'largura' => $dimensoes ? $dimensoes[0] : null,
            'altura' => $dimensoes ? $dimensoes[1] : null,
        ];
    }

    /** @return array{0: int, 1: int}|false */
    private static function dimensoesSvg(string $absoluto): array|false
    {
        $svg = (string) @file_get_contents($absoluto, false, null, 0, 8192);
        if ($svg === '' || ! preg_match('/<svg\b([^>]*)>/is', $svg, $raiz)) {
            return false;
        }

        $atributos = $raiz[1];

        if (preg_match('/\bwidth=["\'](\d+(?:\.\d+)?)(?:px)?["\'][^>]*\bheight=["\'](\d+(?:\.\d+)?)(?:px)?["\']/i', $atributos, $m)
            || preg_match('/\bheight=["\'](\d+(?:\.\d+)?)(?:px)?["\'][^>]*\bwidth=["\'](\d+(?:\.\d+)?)(?:px)?["\']/i', $atributos, $m2)) {
            $w = isset($m[1]) ? (int) round((float) $m[1]) : (int) round((float) ($m2[2] ?? 0));
            $h = isset($m[2]) ? (int) round((float) $m[2]) : (int) round((float) ($m2[1] ?? 0));

            return $w > 0 && $h > 0 ? [$w, $h] : false;
        }

        if (preg_match('/viewBox=["\']\s*[\d.\-]+\s+[\d.\-]+\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s*["\']/i', $atributos, $vb)) {
            $w = (int) round((float) $vb[1]);
            $h = (int) round((float) $vb[2]);

            return $w > 0 && $h > 0 ? [$w, $h] : false;
        }

        return false;
    }

    /**
     * O caminho veio mesmo de um envio deste campo? Usado ao receber o valor do
     * formulário (que é texto) — barreiras: pasta certa, sem travessia, arquivo
     * existe no disco público (ou é um asset estático válido em public/img/).
     */
    public static function caminhoConfere(?string $caminho, string $campo): bool
    {
        if ($caminho === null || $caminho === '') {
            return false;
        }

        $caminho = trim($caminho);

        if (Str::startsWith($caminho, ['http://', 'https://'])) {
            return (bool) filter_var($caminho, FILTER_VALIDATE_URL);
        }

        $caminho = ltrim($caminho, '/');

        if (Str::startsWith($caminho, 'storage/')) {
            $caminho = substr($caminho, 8);
        }

        if (str_contains($caminho, '..') || ! preg_match('#^[\w./-]+$#', $caminho)) {
            return false;
        }

        if (Str::startsWith($caminho, 'img/')) {
            return is_file(public_path($caminho));
        }

        $pasta = self::regra($campo)['pasta'];

        if (! Str::startsWith($caminho, $pasta.'/')) {
            return false;
        }

        return Storage::disk('public')->exists($caminho) || is_file(public_path('storage/'.$caminho));
    }

    /** Apaga um caminho de envio, se ele existir e pertencer àquele campo (nunca apaga assets em public/img). */
    public static function remover(?string $caminho, string $campo): void
    {
        if ($caminho === null || Str::startsWith($caminho, 'img/')) {
            return;
        }

        if (self::caminhoConfere($caminho, $campo)) {
            Storage::disk('public')->delete($caminho);
        }
    }

    public static function textoTamanho(int|float $bytes): string
    {
        if ($bytes >= 1048576) {
            return rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ''), '0'), ',').' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024).' KB';
        }

        return round($bytes).' B';
    }
}
