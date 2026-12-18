<?php
// Banco de Currículos — Sistema de Gestão de Candidatos
// Projeto de estudo/portfólio de Patricia Alves de Almeida, com dados fictícios.
// Em uso real, dados de candidatos exigem cuidado e consentimento (LGPD).

// Proteção quando o sistema é aberto com o servidor embutido do PHP usando
// este arquivo como roteador (comando completo no README): os currículos
// anexados e o banco de dados nunca são entregues por link direto, e os
// demais arquivos (CSS) são servidos normalmente.
if (PHP_SAPI === 'cli-server') {
    // No Windows, __DIR__ e realpath() usam barras invertidas (C:\\...),
    // enquanto a URL usa barras normais. Normalizar tudo para '/' antes de
    // comparar, senão o CSS não é liberado e a tela abre sem estilo.
    $caminhoPedido = str_replace('\\', '/', urldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)));
    $baseSistema = rtrim(str_replace('\\', '/', __DIR__), '/');
    $arquivoReal = realpath(__DIR__ . $caminhoPedido);
    $arquivoPedido = $arquivoReal === false ? false : str_replace('\\', '/', $arquivoReal);
    // Comparações em minúsculas: o Windows não diferencia maiúsculas em pastas.
    $caminhoMinusculo = strtolower($caminhoPedido);
    $arquivoMinusculo = $arquivoPedido === false ? false : strtolower($arquivoPedido);
    $baseMinuscula = strtolower($baseSistema);
    // Qualquer segmento uploads/data no caminho (inclui travessia tipo
    // /assets/../data/...) é negado, mesmo se o arquivo ainda não existir.
    $pastaProtegida = preg_match('#/(uploads|data)(/|$)#', $caminhoMinusculo) === 1
        || preg_match('#(^|/)\.\.(/|$)#', $caminhoMinusculo) === 1
        || ($arquivoMinusculo !== false && (str_starts_with($arquivoMinusculo, $baseMinuscula . '/uploads/')
            || str_starts_with($arquivoMinusculo, $baseMinuscula . '/data/')));
    if ($pastaProtegida) {
        http_response_code(403);
        exit('Acesso negado.');
    }
    // Só a pasta assets/ (CSS) é entregue como arquivo comum. Todo o resto
    // passa pelo sistema: anexo só após login, banco nunca por link direto.
    if (str_starts_with($caminhoMinusculo, '/assets/')
        && $arquivoPedido !== false && is_file($arquivoPedido)
        && str_starts_with($arquivoMinusculo, $baseMinuscula . '/assets/')) {
        return false; // assets/style.css: o servidor entrega
    }
}

require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/helpers.php';

iniciarSessao();
$pdo = conectarBanco();
prepararBanco($pdo);
garantirPastaUploads();

$pagina = $_GET['p'] ?? 'inicio';
$erro = '';

// ---------- Ações (formulários) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'login') {
        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $senha = (string) ($_POST['senha'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE usuario = ?");
        $stmt->execute([$usuario]);
        $u = $stmt->fetch();
        if ($u && password_verify($senha, $u['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $u['id'];
            $_SESSION['usuario_nome'] = $u['usuario'];
            redirecionar('index.php');
        }
        $erro = 'Usuário ou senha não conferem. Tente de novo.';
        $pagina = 'login';
    }

    if (!estaLogada() && $acao !== 'login') {
        redirecionar('index.php?p=login');
    }

    if ($acao === 'salvar') {
        $id = (int) ($_POST['id'] ?? 0);
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $telefone = trim((string) ($_POST['telefone'] ?? ''));
        $cargo = (string) ($_POST['cargo'] ?? 'Camareira');
        $cargoOutro = trim((string) ($_POST['cargo_outro'] ?? ''));
        $experiencia = ($_POST['experiencia'] ?? 'nao') === 'sim' ? 'sim' : 'nao';
        $experienciaDetalhe = trim((string) ($_POST['experiencia_detalhe'] ?? ''));
        $mora = ($_POST['mora_na_cidade'] ?? 'sim') === 'sim' ? 'sim' : 'nao';
        $bairro = trim((string) ($_POST['bairro_cidade'] ?? ''));
        $disponibilidade = trim((string) ($_POST['disponibilidade'] ?? ''));
        $data = (string) ($_POST['data_curriculo'] ?? date('Y-m-d'));
        $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'Recebido');

        if ($nome === '') {
            $erro = 'Escreva o nome da candidata.';
            $pagina = $id > 0 ? 'editar' : 'novo';
        } elseif (!in_array($cargo, CARGOS, true)) {
            $erro = 'Escolha um cargo da lista.';
            $pagina = $id > 0 ? 'editar' : 'novo';
        } elseif (!in_array($status, STATUS_LISTA, true)) {
            $erro = 'Escolha um status da lista.';
            $pagina = $id > 0 ? 'editar' : 'novo';
        } elseif (!DateTime::createFromFormat('Y-m-d', $data)) {
            $erro = 'Confira a data do currículo.';
            $pagina = $id > 0 ? 'editar' : 'novo';
        } else {
            $upload = processarUploadAnexo();
            if (!$upload['ok']) {
                $erro = $upload['erro'];
                $pagina = $id > 0 ? 'editar' : 'novo';
            } else {
                // Anexo que já existia (na edição), para trocar/remover sem perder nada.
                $anexoAtual = ['anexo_arquivo' => '', 'anexo_nome' => '', 'anexo_tipo' => '', 'anexo_tamanho' => 0];
                if ($id > 0) {
                    $stmt = $pdo->prepare("SELECT anexo_arquivo, anexo_nome, anexo_tipo, anexo_tamanho FROM curriculos WHERE id = ?");
                    $stmt->execute([$id]);
                    $achado = $stmt->fetch();
                    if (!$achado) {
                        if ($upload['arquivo'] !== null) apagarArquivoAnexo($upload['arquivo']);
                        redirecionar('index.php');
                    }
                    $anexoAtual = $achado;
                }
                $removerAnexo = isset($_POST['anexo_remover']);
                if ($upload['arquivo'] !== null) {
                    $anexo = ['anexo_arquivo' => $upload['arquivo'], 'anexo_nome' => $upload['nome'], 'anexo_tipo' => $upload['tipo'], 'anexo_tamanho' => $upload['tamanho']];
                } elseif ($removerAnexo) {
                    $anexo = ['anexo_arquivo' => '', 'anexo_nome' => '', 'anexo_tipo' => '', 'anexo_tamanho' => 0];
                } else {
                    $anexo = $anexoAtual;
                }

                try {
                    if ($id > 0) {
                        $stmt = $pdo->prepare("UPDATE curriculos SET nome=?, telefone=?, cargo=?, cargo_outro=?, experiencia=?, experiencia_detalhe=?, mora_na_cidade=?, bairro_cidade=?, disponibilidade=?, data_curriculo=?, observacoes=?, status=?, anexo_arquivo=?, anexo_nome=?, anexo_tipo=?, anexo_tamanho=? WHERE id=?");
                        $stmt->execute([$nome, $telefone, $cargo, $cargoOutro, $experiencia, $experienciaDetalhe, $mora, $bairro, $disponibilidade, $data, $observacoes, $status, $anexo['anexo_arquivo'], $anexo['anexo_nome'], $anexo['anexo_tipo'], $anexo['anexo_tamanho'], $id]);
                        aviso('Currículo de ' . $nome . ' atualizado.');
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO curriculos (nome, telefone, cargo, cargo_outro, experiencia, experiencia_detalhe, mora_na_cidade, bairro_cidade, disponibilidade, data_curriculo, observacoes, status, anexo_arquivo, anexo_nome, anexo_tipo, anexo_tamanho) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$nome, $telefone, $cargo, $cargoOutro, $experiencia, $experienciaDetalhe, $mora, $bairro, $disponibilidade, $data, $observacoes, $status, $anexo['anexo_arquivo'], $anexo['anexo_nome'], $anexo['anexo_tipo'], $anexo['anexo_tamanho']]);
                        aviso('Currículo de ' . $nome . ' guardado.');
                    }
                } catch (Throwable $excecao) {
                    // Se o banco falhar, não deixa arquivo órfão na pasta de anexos.
                    if ($upload['arquivo'] !== null) apagarArquivoAnexo($upload['arquivo']);
                    throw $excecao;
                }

                // Trocou ou removeu: apaga o arquivo antigo do disco.
                if ($anexoAtual['anexo_arquivo'] !== '' && $anexoAtual['anexo_arquivo'] !== $anexo['anexo_arquivo']) {
                    apagarArquivoAnexo($anexoAtual['anexo_arquivo']);
                }
                redirecionar('index.php');
            }
        }
    }

    if ($acao === 'status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if ($id > 0 && in_array($status, STATUS_LISTA, true)) {
            $stmt = $pdo->prepare("UPDATE curriculos SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);
            aviso('Status mudado para ' . $status . '.');
        }
        redirecionar('index.php' . (isset($_POST['voltar']) ? '?' . $_POST['voltar'] : ''));
    }

    if ($acao === 'excluir') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT anexo_arquivo FROM curriculos WHERE id = ?");
            $stmt->execute([$id]);
            $arquivoAnexo = $stmt->fetchColumn();
            $stmt = $pdo->prepare("DELETE FROM curriculos WHERE id = ?");
            $stmt->execute([$id]);
            if ($arquivoAnexo) apagarArquivoAnexo((string) $arquivoAnexo);
            aviso('Currículo excluído.');
        }
        redirecionar('index.php');
    }

    if ($acao === 'apagar_exemplos') {
        $arquivosExemplos = $pdo->query("SELECT anexo_arquivo FROM curriculos WHERE exemplo = 1")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec("DELETE FROM curriculos WHERE exemplo = 1");
        foreach ($arquivosExemplos as $arquivoExemplo) {
            if ($arquivoExemplo) apagarArquivoAnexo((string) $arquivoExemplo);
        }
        aviso('Currículos de exemplo apagados.');
        redirecionar('index.php');
    }

    if ($acao === 'trocar_senha') {
        $atual = (string) ($_POST['senha_atual'] ?? '');
        $nova = (string) ($_POST['senha_nova'] ?? '');
        $repete = (string) ($_POST['senha_repete'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
        $stmt->execute([$_SESSION['usuario_id']]);
        $u = $stmt->fetch();
        if (!$u || !password_verify($atual, $u['senha_hash'])) {
            $erro = 'A senha atual não confere.';
            $pagina = 'senha';
        } elseif (strlen($nova) < 6) {
            $erro = 'A senha nova precisa ter pelo menos 6 letras ou números.';
            $pagina = 'senha';
        } elseif ($nova !== $repete) {
            $erro = 'A senha nova e a repetição não são iguais.';
            $pagina = 'senha';
        } else {
            $stmt = $pdo->prepare("UPDATE usuarios SET senha_hash = ? WHERE id = ?");
            $stmt->execute([password_hash($nova, PASSWORD_DEFAULT), $_SESSION['usuario_id']]);
            aviso('Senha trocada. Guarde bem a nova senha.');
            redirecionar('index.php');
        }
    }
}

if ($pagina === 'sair') {
    session_destroy();
    redirecionar('index.php?p=login');
}

if (!estaLogada()) {
    $pagina = 'login';
}

// Ver/baixar o currículo anexado. Só depois do login, e o arquivo nunca é
// servido por link direto: quem entrega é este script, conferindo o nome.
if ($pagina === 'anexo') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT anexo_arquivo, anexo_nome FROM curriculos WHERE id = ?");
    $stmt->execute([$id]);
    $registro = $stmt->fetch();
    $arquivo = $registro ? (string) $registro['anexo_arquivo'] : '';
    if (preg_match('/^[a-f0-9]{32}\.(pdf|doc|docx|jpg|png)$/', $arquivo) !== 1
        || !is_file(pastaUploads() . '/' . $arquivo)) {
        http_response_code(404);
        exit('Currículo anexado não encontrado.');
    }
    $extensao = pathinfo($arquivo, PATHINFO_EXTENSION);
    $nomeBaixar = trim((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', (string) $registro['anexo_nome']));
    if ($nomeBaixar === '') {
        $nomeBaixar = 'curriculo.' . $extensao;
    }
    // PDF e foto abrem na tela; Word baixa para abrir no computador.
    $comoAbrir = in_array($extensao, ['pdf', 'jpg', 'png'], true) ? 'inline' : 'attachment';
    header('Content-Type: ' . ANEXO_MIME_CANONICO[$extensao]);
    header('Content-Length: ' . filesize(pastaUploads() . '/' . $arquivo));
    header('Content-Disposition: ' . $comoAbrir . '; filename="' . $nomeBaixar . '"; filename*=UTF-8\'\'' . rawurlencode($nomeBaixar));
    header('X-Content-Type-Options: nosniff');
    readfile(pastaUploads() . '/' . $arquivo);
    exit;
}

// ---------- Cabeçalho ----------
function cabecalho(string $titulo): void
{
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' — Banco de Currículos</title>';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header class="topo"><h1>Banco de Currículos</h1>';
    echo '<p>Projeto de estudo/portfólio — dados fictícios de demonstração</p></header><main>';
    if (!empty($_SESSION['aviso'])) {
        echo '<div class="aviso">' . e($_SESSION['aviso']) . '</div>';
        unset($_SESSION['aviso']);
    }
}

function rodape(): void
{
    echo '</main><footer>Projeto de estudo de Patricia Alves de Almeida — nenhum dado real de candidato nesta demonstração.</footer></body></html>';
}

// ---------- Telas ----------
if ($pagina === 'login') {
    cabecalho('Entrar');
    echo '<div class="aviso">Demonstração de portfólio — entre com o usuário <strong>admin</strong> e a senha <strong>admin123</strong>. Os currículos exibidos são fictícios.</div>';
    if ($erro) echo '<div class="erro">' . e($erro) . '</div>';
    echo '<form class="formulario" method="post">';
    echo campoCsrf();
    echo '<input type="hidden" name="acao" value="login">';
    echo '<div class="campo"><label for="usuario">Usuário</label>';
    echo '<input id="usuario" name="usuario" type="text" autocomplete="username" required></div>';
    echo '<div class="campo"><label for="senha">Senha</label>';
    echo '<input id="senha" name="senha" type="password" autocomplete="current-password" required></div>';
    echo '<button class="botao grande dourado" type="submit">Entrar</button>';
    echo '</form>';
    rodape();
    exit;
}

if ($pagina === 'novo' || $pagina === 'editar') {
    $c = [
        'id' => 0, 'nome' => '', 'telefone' => '', 'cargo' => 'Camareira', 'cargo_outro' => '',
        'experiencia' => 'nao', 'experiencia_detalhe' => '', 'mora_na_cidade' => 'sim',
        'bairro_cidade' => '', 'disponibilidade' => '', 'data_curriculo' => date('Y-m-d'),
        'observacoes' => '', 'status' => 'Recebido',
        'anexo_arquivo' => '', 'anexo_nome' => '', 'anexo_tipo' => '', 'anexo_tamanho' => 0,
    ];
    if ($pagina === 'editar') {
        $id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
        $stmt = $pdo->prepare("SELECT * FROM curriculos WHERE id = ?");
        $stmt->execute([$id]);
        $achado = $stmt->fetch();
        if (!$achado) redirecionar('index.php');
        $c = $achado;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (array_keys($c) as $campo) {
            if (isset($_POST[$campo])) $c[$campo] = $_POST[$campo];
        }
    }

    cabecalho($pagina === 'novo' ? 'Novo currículo' : 'Editar currículo');
    if ($erro) echo '<div class="erro">' . e($erro) . '</div>';
    echo '<form class="formulario" method="post" enctype="multipart/form-data">';
    echo campoCsrf();
    echo '<input type="hidden" name="acao" value="salvar">';
    echo '<input type="hidden" name="id" value="' . (int) $c['id'] . '">';

    echo '<div class="campo"><label for="nome">Nome da candidata</label>';
    echo '<input id="nome" name="nome" type="text" required value="' . e($c['nome']) . '"></div>';

    echo '<div class="campo"><label for="telefone">Telefone / WhatsApp</label>';
    echo '<input id="telefone" name="telefone" type="tel" placeholder="(00) 90000-0000" value="' . e($c['telefone']) . '"></div>';

    echo '<div class="campo"><label for="cargo">Cargo pretendido</label><select id="cargo" name="cargo">';
    foreach (CARGOS as $cargo) {
        $sel = $c['cargo'] === $cargo ? ' selected' : '';
        echo '<option value="' . e($cargo) . '"' . $sel . '>' . e($cargo) . '</option>';
    }
    echo '</select></div>';

    echo '<div class="campo"><label for="cargo_outro">Se escolheu Outro, qual cargo?</label>';
    echo '<input id="cargo_outro" name="cargo_outro" type="text" value="' . e($c['cargo_outro']) . '"></div>';

    echo '<div class="campo"><label>Tem experiência na função?</label><div class="opcoes">';
    echo '<label><input type="radio" name="experiencia" value="sim"' . ($c['experiencia'] === 'sim' ? ' checked' : '') . '> Sim</label>';
    echo '<label><input type="radio" name="experiencia" value="nao"' . ($c['experiencia'] !== 'sim' ? ' checked' : '') . '> Não</label>';
    echo '</div></div>';

    echo '<div class="campo"><label for="experiencia_detalhe">Experiência: onde e quanto tempo?</label>';
    echo '<input id="experiencia_detalhe" name="experiencia_detalhe" type="text" placeholder="Ex.: 2 anos na função" value="' . e($c['experiencia_detalhe']) . '"></div>';

    echo '<div class="campo"><label>Mora na cidade da vaga?</label><div class="opcoes">';
    echo '<label><input type="radio" name="mora_na_cidade" value="sim"' . ($c['mora_na_cidade'] === 'sim' ? ' checked' : '') . '> Sim</label>';
    echo '<label><input type="radio" name="mora_na_cidade" value="nao"' . ($c['mora_na_cidade'] !== 'sim' ? ' checked' : '') . '> Não</label>';
    echo '</div></div>';

    echo '<div class="campo"><label for="bairro_cidade">Bairro ou cidade</label>';
    echo '<input id="bairro_cidade" name="bairro_cidade" type="text" value="' . e($c['bairro_cidade']) . '"></div>';

    echo '<div class="campo"><label for="disponibilidade">Disponibilidade de horário / escala</label>';
    echo '<input id="disponibilidade" name="disponibilidade" type="text" placeholder="Ex.: escala 5x2, turno da manhã" value="' . e($c['disponibilidade']) . '"></div>';

    echo '<div class="campo"><label for="data_curriculo">Data em que o currículo chegou</label>';
    echo '<input id="data_curriculo" name="data_curriculo" type="date" required value="' . e($c['data_curriculo']) . '"></div>';

    echo '<div class="campo"><label for="status">Status</label><select id="status" name="status">';
    foreach (STATUS_LISTA as $status) {
        $sel = $c['status'] === $status ? ' selected' : '';
        echo '<option value="' . e($status) . '"' . $sel . '>' . e($status) . '</option>';
    }
    echo '</select></div>';

    echo '<div class="campo"><label for="observacoes">Observações</label>';
    echo '<textarea id="observacoes" name="observacoes" rows="4">' . e($c['observacoes']) . '</textarea></div>';

    echo '<div class="campo"><label for="anexo">Anexar currículo (PDF, Word ou foto)</label>';
    if (!empty($c['anexo_arquivo'])) {
        echo '<div class="anexo-atual">';
        echo '<p>Currículo já anexado: <strong>' . e($c['anexo_nome']) . '</strong> (' . e(tamanhoBonito((int) $c['anexo_tamanho'])) . ')</p>';
        echo '<p><a class="botao claro" target="_blank" rel="noopener" href="index.php?p=anexo&id=' . (int) $c['id'] . '">Ver currículo</a></p>';
        echo '<label class="remover-anexo"><input type="checkbox" name="anexo_remover" value="1"> Remover o anexo</label>';
        echo '</div>';
    }
    echo '<input id="anexo" name="anexo" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/jpeg,image/png">';
    echo '<p class="dica">Toque para escolher o arquivo do currículo. Aceita PDF, DOC, DOCX, JPG ou PNG, até 10 MB.'
        . (!empty($c['anexo_arquivo']) ? ' Para trocar, escolha outro arquivo: o antigo é apagado.' : '')
        . '</p></div>';

    echo '<button class="botao grande dourado" type="submit">Guardar currículo</button>';
    echo '<p style="text-align:center; margin-top:18px;"><a class="botao claro" href="index.php">Voltar sem guardar</a></p>';
    echo '</form>';
    rodape();
    exit;
}

if ($pagina === 'senha') {
    cabecalho('Trocar senha');
    if ($erro) echo '<div class="erro">' . e($erro) . '</div>';
    echo '<form class="formulario" method="post">';
    echo campoCsrf();
    echo '<input type="hidden" name="acao" value="trocar_senha">';
    echo '<div class="campo"><label for="senha_atual">Senha atual</label>';
    echo '<input id="senha_atual" name="senha_atual" type="password" required></div>';
    echo '<div class="campo"><label for="senha_nova">Senha nova</label>';
    echo '<input id="senha_nova" name="senha_nova" type="password" required>';
    echo '<p class="dica">Pelo menos 6 letras ou números.</p></div>';
    echo '<div class="campo"><label for="senha_repete">Repita a senha nova</label>';
    echo '<input id="senha_repete" name="senha_repete" type="password" required></div>';
    echo '<button class="botao grande dourado" type="submit">Trocar a senha</button>';
    echo '<p style="text-align:center; margin-top:18px;"><a class="botao claro" href="index.php">Voltar</a></p>';
    echo '</form>';
    rodape();
    exit;
}

// ---------- Tela principal: contadores, busca e cartões ----------
$busca = trim((string) ($_GET['busca'] ?? ''));
$filtroStatus = (string) ($_GET['status'] ?? '');
$filtroCargo = (string) ($_GET['cargo'] ?? '');
if (!in_array($filtroStatus, STATUS_LISTA, true)) $filtroStatus = '';
if (!in_array($filtroCargo, CARGOS, true)) $filtroCargo = '';

$total = (int) $pdo->query("SELECT COUNT(*) FROM curriculos")->fetchColumn();
$porStatus = [];
foreach (STATUS_LISTA as $status) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM curriculos WHERE status = ?");
    $stmt->execute([$status]);
    $porStatus[$status] = (int) $stmt->fetchColumn();
}
$temExemplos = (int) $pdo->query("SELECT COUNT(*) FROM curriculos WHERE exemplo = 1")->fetchColumn();

$sql = "SELECT * FROM curriculos WHERE 1=1";
$params = [];
if ($busca !== '') {
    $sql .= " AND (nome LIKE ? OR cargo LIKE ? OR cargo_outro LIKE ?)";
    $params[] = '%' . $busca . '%';
    $params[] = '%' . $busca . '%';
    $params[] = '%' . $busca . '%';
}
if ($filtroStatus !== '') {
    $sql .= " AND status = ?";
    $params[] = $filtroStatus;
}
if ($filtroCargo !== '') {
    $sql .= " AND cargo = ?";
    $params[] = $filtroCargo;
}
$sql .= " ORDER BY data_curriculo DESC, id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$curriculos = $stmt->fetchAll();

$voltar = http_build_query(array_filter(['busca' => $busca, 'status' => $filtroStatus, 'cargo' => $filtroCargo]));

cabecalho('Currículos');

echo '<div class="contadores">';
echo '<div class="contador"><span class="numero">' . $total . '</span><span class="rotulo">Total</span></div>';
foreach (STATUS_LISTA as $status) {
    echo '<div class="contador"><span class="numero">' . $porStatus[$status] . '</span><span class="rotulo">' . e($status) . '</span></div>';
}
echo '</div>';

echo '<div class="acoes-topo">';
echo '<a class="botao dourado" href="index.php?p=novo">+ Novo currículo</a>';
echo '<a class="botao claro" href="index.php?p=senha">Trocar senha</a>';
echo '<a class="botao claro" href="index.php?p=sair">Sair</a>';
echo '</div>';

if ($temExemplos > 0) {
    echo '<form method="post" style="margin-bottom:26px;" onsubmit="return confirm(\'Apagar os currículos de exemplo?\');">';
    echo campoCsrf();
    echo '<input type="hidden" name="acao" value="apagar_exemplos">';
    echo '<button class="botao vermelho" type="submit">Apagar currículos de exemplo</button>';
    echo '</form>';
}

echo '<div class="busca">';
echo '<form method="get">';
echo '<label for="busca">Buscar por nome ou cargo</label>';
echo '<input id="busca" name="busca" type="text" value="' . e($busca) . '" placeholder="Digite e aperte Buscar">';
echo '<label for="cargo">Cargo</label><select id="cargo" name="cargo">';
echo '<option value="">Todos os cargos</option>';
foreach (CARGOS as $cargo) {
    $sel = $filtroCargo === $cargo ? ' selected' : '';
    echo '<option value="' . e($cargo) . '"' . $sel . '>' . e($cargo) . '</option>';
}
echo '</select>';
if ($filtroStatus !== '') {
    echo '<input type="hidden" name="status" value="' . e($filtroStatus) . '">';
}
echo '<button class="botao grande" type="submit">Buscar</button>';
echo '</form>';

echo '<p style="font-weight:bold; margin:22px 0 8px;">Filtrar por status:</p><div class="filtros">';
$base = array_filter(['busca' => $busca, 'cargo' => $filtroCargo]);
echo '<a class="filtro' . ($filtroStatus === '' ? ' ativo' : '') . '" href="index.php?' . e(http_build_query($base)) . '">Todos</a>';
foreach (STATUS_LISTA as $status) {
    $q = $base;
    $q['status'] = $status;
    echo '<a class="filtro' . ($filtroStatus === $status ? ' ativo' : '') . '" href="index.php?' . e(http_build_query($q)) . '">' . e($status) . '</a>';
}
echo '</div></div>';

if (count($curriculos) === 0) {
    echo '<div class="vazio">Nenhum currículo encontrado aqui.<br>Toque em <strong>+ Novo currículo</strong> para guardar o primeiro.</div>';
}

foreach ($curriculos as $c) {
    echo '<article class="cartao borda-' . substr(classeStatus($c['status']), 3) . '">';
    echo '<span class="selo ' . classeStatus($c['status']) . '">' . e($c['status']) . '</span>';
    if ((int) $c['exemplo'] === 1) echo '<span class="exemplo-tag">EXEMPLO</span>';
    echo '<h2>' . e($c['nome']) . '</h2>';
    echo '<p class="cargo">' . e(cargoExibido($c)) . '</p>';
    if ($c['telefone'] !== '') {
        echo '<p><span class="rotulo">Telefone:</span> ' . e($c['telefone']) . '</p>';
    }
    echo '<p><span class="rotulo">Experiência:</span> ' . ($c['experiencia'] === 'sim' ? 'Sim' : 'Não');
    if ($c['experiencia_detalhe'] !== '') echo ' — ' . e($c['experiencia_detalhe']);
    echo '</p>';
    echo '<p><span class="rotulo">Mora na cidade:</span> ' . ($c['mora_na_cidade'] === 'sim' ? 'Sim' : 'Não');
    if ($c['bairro_cidade'] !== '') echo ' — ' . e($c['bairro_cidade']);
    echo '</p>';
    if ($c['disponibilidade'] !== '') {
        echo '<p><span class="rotulo">Disponibilidade:</span> ' . e($c['disponibilidade']) . '</p>';
    }
    echo '<p><span class="rotulo">Currículo chegou em:</span> ' . e(dataBonita($c['data_curriculo'])) . '</p>';
    if ($c['observacoes'] !== '') {
        echo '<p><span class="rotulo">Observações:</span> ' . nl2br(e($c['observacoes'])) . '</p>';
    }

    if (!empty($c['anexo_arquivo'])) {
        echo '<p><span class="rotulo">Currículo anexado:</span> ' . e($c['anexo_nome']) . ' (' . e(tamanhoBonito((int) $c['anexo_tamanho'])) . ')</p>';
    }

    echo '<div class="trocar-status"><p>Mudar status:</p><div class="botoes-status">';
    foreach (STATUS_LISTA as $status) {
        echo '<form method="post" style="display:inline;">';
        echo campoCsrf();
        echo '<input type="hidden" name="acao" value="status">';
        echo '<input type="hidden" name="id" value="' . (int) $c['id'] . '">';
        echo '<input type="hidden" name="status" value="' . e($status) . '">';
        echo '<input type="hidden" name="voltar" value="' . e($voltar) . '">';
        echo '<button type="submit" class="' . ($c['status'] === $status ? 'atual' : '') . '">' . e($status) . '</button>';
        echo '</form>';
    }
    echo '</div></div>';

    echo '<div class="acoes-cartao">';
    if (!empty($c['anexo_arquivo'])) {
        echo '<a class="botao dourado" target="_blank" rel="noopener" href="index.php?p=anexo&id=' . (int) $c['id'] . '">Ver currículo</a>';
    }
    if ($c['telefone'] !== '') {
        echo '<a class="botao verde" target="_blank" rel="noopener" href="' . e(linkWhatsapp($c['telefone'])) . '">WhatsApp</a>';
    }
    echo '<a class="botao" href="index.php?p=editar&id=' . (int) $c['id'] . '">Editar</a>';
    echo '<form method="post" onsubmit="return confirm(\'Excluir o currículo de ' . e(addslashes($c['nome'])) . '? Não tem volta.\');">';
    echo campoCsrf();
    echo '<input type="hidden" name="acao" value="excluir">';
    echo '<input type="hidden" name="id" value="' . (int) $c['id'] . '">';
    echo '<button class="botao vermelho" type="submit">Excluir</button>';
    echo '</form>';
    echo '</div>';
    echo '</article>';
}

rodape();
