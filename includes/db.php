<?php
// Banco de Currículos — Sistema de Gestão de Candidatos (projeto de estudo/portfólio).
// Conexão com o banco de dados SQLite (um arquivo só, fácil de fazer backup).

function conectarBanco(): PDO
{
    $pasta = __DIR__ . '/../data';
    if (!is_dir($pasta)) {
        mkdir($pasta, 0775, true);
    }
    $pdo = new PDO('sqlite:' . $pasta . '/curriculos.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function prepararBanco(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario TEXT NOT NULL UNIQUE,
        senha_hash TEXT NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS curriculos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        telefone TEXT NOT NULL DEFAULT '',
        cargo TEXT NOT NULL DEFAULT 'Camareira',
        cargo_outro TEXT NOT NULL DEFAULT '',
        experiencia TEXT NOT NULL DEFAULT 'nao',
        experiencia_detalhe TEXT NOT NULL DEFAULT '',
        mora_na_cidade TEXT NOT NULL DEFAULT 'sim',
        bairro_cidade TEXT NOT NULL DEFAULT '',
        disponibilidade TEXT NOT NULL DEFAULT '',
        data_curriculo TEXT NOT NULL,
        observacoes TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'Recebido',
        anexo_arquivo TEXT NOT NULL DEFAULT '',
        anexo_nome TEXT NOT NULL DEFAULT '',
        anexo_tipo TEXT NOT NULL DEFAULT '',
        anexo_tamanho INTEGER NOT NULL DEFAULT 0,
        exemplo INTEGER NOT NULL DEFAULT 0,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");

    // Atualização automática: quem já usava o sistema ganha as colunas do
    // anexo sem perder nenhum currículo nem a senha já trocada.
    $colunas = [];
    foreach ($pdo->query("PRAGMA table_info(curriculos)") as $coluna) {
        $colunas[$coluna['name']] = true;
    }
    $colunasDoAnexo = [
        'anexo_arquivo' => "TEXT NOT NULL DEFAULT ''",
        'anexo_nome' => "TEXT NOT NULL DEFAULT ''",
        'anexo_tipo' => "TEXT NOT NULL DEFAULT ''",
        'anexo_tamanho' => "INTEGER NOT NULL DEFAULT 0",
    ];
    foreach ($colunasDoAnexo as $nomeColuna => $definicao) {
        if (!isset($colunas[$nomeColuna])) {
            $pdo->exec("ALTER TABLE curriculos ADD COLUMN $nomeColuna $definicao");
        }
    }

    // Usuário de demonstração para avaliação do portfólio. A senha fica guardada como hash, nunca em texto puro.
    // Em uso real, troque esta credencial imediatamente.
    $total = (int) $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    if ($total === 0) {
        $stmt = $pdo->prepare("INSERT INTO usuarios (usuario, senha_hash) VALUES (?, ?)");
        $stmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT)]);
    }

    // Currículos de exemplo (fictícios), só na primeira abertura, para ver funcionando.
    // A marca em "config" impede que eles voltem depois de apagados.
    $pdo->exec("CREATE TABLE IF NOT EXISTS config (chave TEXT PRIMARY KEY, valor TEXT)");
    $jaCriou = $pdo->query("SELECT valor FROM config WHERE chave = 'exemplos_criados'")->fetchColumn();
    if (!$jaCriou) {
        $pdo->exec("INSERT OR IGNORE INTO config (chave, valor) VALUES ('exemplos_criados', 'sim')");
        $exemplos = [
            ['Maria Exemplo da Silva', '(00) 90000-0001', 'Camareira', '', 'sim', '2 anos na função', 'sim', 'Centro', 'Escala 5x2, manhã', date('Y-m-d'), 'Currículo de exemplo — pode apagar.', 'Recebido', 1],
            ['Joana Exemplo Souza', '(00) 90000-0002', 'Recepcionista', '', 'sim', '1 ano em recepção', 'sim', 'Setor Norte', 'Turno da tarde', date('Y-m-d'), 'Currículo de exemplo — pode apagar.', 'Triagem', 1],
            ['Ana Exemplo Pereira', '(00) 90000-0003', 'Auxiliar de lavanderia', '', 'nao', '', 'nao', 'Cidade vizinha', 'Horário comercial', date('Y-m-d'), 'Currículo de exemplo — pode apagar.', 'Banco de reserva', 1],
        ];
        $stmt = $pdo->prepare("INSERT INTO curriculos
            (nome, telefone, cargo, cargo_outro, experiencia, experiencia_detalhe, mora_na_cidade, bairro_cidade, disponibilidade, data_curriculo, observacoes, status, exemplo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($exemplos as $e) {
            $stmt->execute($e);
        }
    }
}
