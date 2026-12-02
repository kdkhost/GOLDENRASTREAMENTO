<?php

namespace Tests\Unit;

use App\Support\Envio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A extensão que vai para o disco é a do conteúdo do arquivo, e ela precisa estar
 * entre os formatos que o campo aceita. O nome enviado pelo navegador não decide
 * nada — é justamente o que quem faz o upload controla.
 */
class ExtensaoDoArquivoEnviadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function arquivoComConteudo(string $conteudo, string $nome): UploadedFile
    {
        $destino = tempnam(sys_get_temp_dir(), 'envio-');
        file_put_contents($destino, $conteudo);

        return new UploadedFile($destino, $nome, null, null, true);
    }

    public function test_script_batizado_de_jpg_e_recusado_antes_de_tocar_o_disco(): void
    {
        $recusado = false;

        try {
            Envio::guardar($this->arquivoComConteudo("<?php echo 'oi'; ?>\n", 'capa.jpg'), 'produto_imagem');
        } catch (ValidationException $e) {
            $recusado = true;
            $this->assertStringContainsString('JPG, JPEG, PNG, WEBP', $e->errors()['arquivo'][0]);
        }

        $this->assertTrue($recusado, 'O script foi gravado como arquivo de imagem.');
        $this->assertSame([], Storage::disk('public')->allFiles(''));
    }

    public function test_script_batizado_de_pdf_e_recusado_no_campo_de_documentos(): void
    {
        $this->expectException(ValidationException::class);

        Envio::guardar($this->arquivoComConteudo("<?php echo 'oi'; ?>\n", 'notas.pdf'), 'pedido_documento');
    }

    public function test_o_nome_gravado_e_legivel_e_a_extensao_veio_do_conteudo(): void
    {
        $caminho = Envio::guardar(
            UploadedFile::fake()->image('rastreador j16 original.png', 640, 480),
            'produto_imagem'
        )['caminho'];

        $this->assertMatchesRegularExpression('#^produtos/rastreador-j16-original-[a-zA-Z0-9]{8}\.png$#', $caminho);
        Storage::disk('public')->assertExists($caminho);
    }

    public function test_site_imagem_aceita_ico_binario_valido(): void
    {
        // Cabeçalho mínimo válido de arquivo .ico (reserved=0, type=1, count=1, dir 16 bytes)
        $ico = "\x00\x00\x01\x00\x01\x00\x10\x10\x00\x00\x01\x00\x20\x00\x04\x00\x00\x00\x16\x00\x00\x00PNG0";
        $caminho = Envio::guardar($this->arquivoComConteudo($ico, 'favicon.ico'), 'site_imagem')['caminho'];

        $this->assertMatchesRegularExpression('#^site/favicon-[a-zA-Z0-9]{8}\.ico$#', $caminho);
        Storage::disk('public')->assertExists($caminho);
    }

    public function test_site_imagem_sanitiza_svg_removendo_scripts_e_event_handlers(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40"><script>alert(1)</script><circle onclick="evil()" cx="10" cy="10" r="5"/><a href="javascript:alert(2)"><rect width="10" height="10"/></a></svg>';
        $caminho = Envio::guardar($this->arquivoComConteudo($svg, 'marca-golden.svg'), 'site_imagem')['caminho'];

        $this->assertMatchesRegularExpression('#^site/marca-golden-[a-zA-Z0-9]{8}\.svg$#', $caminho);
        $gravado = (string) Storage::disk('public')->get($caminho);
        $this->assertStringNotContainsString('<script', $gravado);
        $this->assertStringNotContainsString('onclick=', $gravado);
        $this->assertStringNotContainsString('javascript:', strtolower($gravado));

        $desc = Envio::descritor($caminho, 'site_imagem');
        $this->assertSame(120, $desc['largura']);
        $this->assertSame(40, $desc['altura']);
    }
}
