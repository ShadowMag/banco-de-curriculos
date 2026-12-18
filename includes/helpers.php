<?php
// Funções de apoio: segurança, listas fixas e formatação.
// Autora: Patricia Alves de Almeida — projeto de estudo/portfólio.

const CARGOS = [
    'Camareira',
    'Auxiliar de cozinha',
    'Auxiliar de limpeza',
    'Auxiliar de lavanderia',
    'Recepcionista',
    'Gerente',
    'Outro',
];

const STATUS_LISTA = [
    'Recebido',
    'Triagem',
    'Entrevista',
    'Aprovada',
    'Não selecionada',
    'Banco de reserva',
];

function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function estaLogada(): bool
{
    return !empty($_SESSION['usuario_id']);
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(tokenCsrf()) . '">';
}

function conferirCsrf(): void
{
    if (!hash_equals(tokenCsrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

function redirecionar(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function aviso(string $mensagem): void
{
    $_SESSION['aviso'] = $mensagem;
}

function classeStatus(string $status): string
{
    $mapa = [
        'Recebido' => 'st-recebido',
        'Triagem' => 'st-triagem',
        'Entrevista' => 'st-entrevista',
        'Aprovada' => 'st-aprovada',
        'Não selecionada' => 'st-nao',
        'Banco de reserva' => 'st-reserva',
    ];
    return $mapa[$status] ?? 'st-recebido';
}

function linkWhatsapp(string $telefone): string
{
    $digitos = preg_replace('/\D+/', '', $telefone);
    if (strlen($digitos) === 10 || strlen($digitos) === 11) {
        $digitos = '55' . $digitos;
    }
    return 'https://wa.me/' . $digitos;
}

function dataBonita(string $data): string
{
    $d = DateTime::createFromFormat('Y-m-d', $data);
    return $d ? $d->format('d/m/Y') : $data;
}

function cargoExibido(array $c): string
{
    if ($c['cargo'] === 'Outro' && trim($c['cargo_outro']) !== '') {
        return $c['cargo_outro'];
    }
    return $c['cargo'];
}

// ---------- Anexo do currículo (arquivo PDF, Word ou foto) ----------

// Tamanho máximo do anexo: 10 MB.
const ANEXO_TAMANHO_MAXIMO = 10 * 1024 * 1024;

// Extensões aceitas e os tipos reais (MIME) que cada uma pode ter.
// Qualquer outra extensão — inclusive .php — é recusada.
const ANEXO_TIPOS_ACEITOS = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'jpg'  => ['image/jpeg'],
    'png'  => ['image/png'],
];

// Tipo usado ao mostrar/baixar o anexo (sempre um destes, nunca o que veio do envio).
const ANEXO_MIME_CANONICO = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'jpg'  => 'image/jpeg',
    'png'  => 'image/png',
];

function pastaUploads(): string
{
    return __DIR__ . '/../uploads';
}

// Cria a pasta de anexos já protegida: ninguém abre os arquivos direto pelo
// navegador e nenhum arquivo de lá é executado. O anexo só sai pelo botão
// "Ver currículo", depois do login.
function garantirPastaUploads(): void
{
    $pasta = pastaUploads();
    if (!is_dir($pasta)) {
        mkdir($pasta, 0775, true);
    }
    $indice = $pasta . '/index.php';
    if (!file_exists($indice)) {
        file_put_contents($indice, "<?php\n// Esta pasta guarda os currículos anexados. Ninguém deve abrir pelo navegador.\nhttp_response_code(403);\nexit('Acesso negado.');\n");
    }
    $htaccess = $pasta . '/.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess, "# Currículos anexados: sem acesso direto e sem executar nada daqui.\nRequire all denied\nphp_flag engine off\nRemoveHandler .php .phtml .phar\nRemoveType .php .phtml .phar\n");
    }
}

// Apaga um arquivo de anexo, conferindo antes que o nome é um dos nossos
// (nome aleatório gerado pelo sistema), para nunca apagar outra coisa.
function apagarArquivoAnexo(?string $arquivo): void
{
    $arquivo = (string) $arquivo;
    if (preg_match('/^[a-f0-9]{32}\.(pdf|doc|docx|jpg|png)$/', $arquivo) === 1) {
        $caminho = pastaUploads() . '/' . $arquivo;
        if (is_file($caminho)) {
            unlink($caminho);
        }
    }
}

function tamanhoBonito(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
    return $bytes . ' bytes';
}

// Recebe o arquivo do campo "anexo", confere tipo e tamanho no servidor e
// guarda com nome aleatório (o nome enviado nunca é usado no disco).
// Retorna: ['ok' => true, 'arquivo' => null] quando nenhum arquivo foi escolhido;
// ['ok' => false, 'erro' => '...'] quando o arquivo não serve;
// ['ok' => true, 'arquivo' => '...', 'nome' => '...', 'tipo' => '...', 'tamanho' => N] quando guardou.
function processarUploadAnexo(): array
{
    if (empty($_FILES['anexo']) || ($_FILES['anexo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'arquivo' => null];
    }

    $envio = $_FILES['anexo'];
    if ($envio['error'] === UPLOAD_ERR_INI_SIZE || $envio['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'erro' => 'O arquivo do currículo é grande demais para o limite atual do servidor. Abra o sistema com o comando completo do README, que aceita anexos de até 10 MB.'];
    }
    if ($envio['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($envio['tmp_name'])) {
        return ['ok' => false, 'erro' => 'Não deu para receber o arquivo do currículo. Tente de novo.'];
    }

    $tamanho = (int) $envio['size'];
    if ($tamanho <= 0) {
        return ['ok' => false, 'erro' => 'O arquivo do currículo está vazio. Escolha outro arquivo.'];
    }
    if ($tamanho > ANEXO_TAMANHO_MAXIMO) {
        return ['ok' => false, 'erro' => 'O arquivo do currículo é grande demais. O limite é 10 MB.'];
    }

    $nomeOriginal = (string) $envio['name'];
    $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($extensao === 'jpeg') {
        $extensao = 'jpg';
    }
    if (!isset(ANEXO_TIPOS_ACEITOS[$extensao])) {
        return ['ok' => false, 'erro' => 'Esse tipo de arquivo não serve como currículo. Use PDF, DOC, DOCX, JPG ou PNG.'];
    }

    // Confere o tipo de verdade do arquivo, não só o nome dele.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($envio['tmp_name']);
    if (!in_array($mime, ANEXO_TIPOS_ACEITOS[$extensao], true)) {
        return ['ok' => false, 'erro' => 'O arquivo não parece ser um ' . strtoupper($extensao) . ' de verdade. Confira e tente de novo.'];
    }
    if ($extensao === 'pdf') {
        $inicio = (string) file_get_contents($envio['tmp_name'], false, null, 0, 5);
        if ($inicio !== '%PDF-') {
            return ['ok' => false, 'erro' => 'O arquivo não parece ser um PDF de verdade. Confira e tente de novo.'];
        }
    }
    if ($extensao === 'docx' && $mime === 'application/zip' && class_exists('ZipArchive')) {
        // DOCX é um zip com word/document.xml dentro; zip comum disfarçado não passa.
        $zip = new ZipArchive();
        $ehDocx = $zip->open($envio['tmp_name']) === true && $zip->locateName('word/document.xml') !== false;
        if ($zip->numFiles > 0) {
            $zip->close();
        }
        if (!$ehDocx) {
            return ['ok' => false, 'erro' => 'O arquivo não parece ser um DOCX de verdade. Confira e tente de novo.'];
        }
    }
    if ($extensao === 'jpg' || $extensao === 'png') {
        $imagem = @getimagesize($envio['tmp_name']);
        $tipoEsperado = $extensao === 'jpg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;
        if (!$imagem || $imagem[2] !== $tipoEsperado) {
            return ['ok' => false, 'erro' => 'O arquivo não parece ser uma foto ' . strtoupper($extensao) . ' de verdade. Confira e tente de novo.'];
        }
    }

    garantirPastaUploads();
    $nomeGuardado = bin2hex(random_bytes(16)) . '.' . $extensao;
    if (!move_uploaded_file($envio['tmp_name'], pastaUploads() . '/' . $nomeGuardado)) {
        return ['ok' => false, 'erro' => 'Não deu para guardar o arquivo do currículo. Tente de novo.'];
    }
    @chmod(pastaUploads() . '/' . $nomeGuardado, 0644);

    // Nome original só para mostrar na tela, limpo de caracteres estranhos.
    $nomeMostrar = trim((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', basename($nomeOriginal)));
    if ($nomeMostrar === '') {
        $nomeMostrar = 'curriculo.' . $extensao;
    }

    return [
        'ok' => true,
        'arquivo' => $nomeGuardado,
        'nome' => $nomeMostrar,
        'tipo' => ANEXO_MIME_CANONICO[$extensao],
        'tamanho' => $tamanho,
    ];
}
