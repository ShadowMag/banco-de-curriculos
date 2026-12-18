# Banco de Currículos — Sistema de Gestão de Candidatos

> **Projeto de estudo/portfólio**, desenvolvido por **Patricia Alves de Almeida**.
> Todos os currículos exibidos na demonstração são **fictícios**. Este repositório
> não contém dados reais de candidatos, telefones reais nem credenciais pessoais.

Sistema web em **PHP + SQLite** para guardar e organizar currículos recebidos
em processos seletivos, pensado para leitura confortável: **letras grandes,
alto contraste, cartões simples e botões grandes**, sem planilhas cheias de
informações. Funciona no computador e no celular.

## Login de demonstração

Para recrutadores e avaliadores testarem o sistema:

- Usuário: `admin`
- Senha: `admin123`

É uma credencial pública de demonstração, só para avaliação do portfólio.
**Em qualquer uso real, troque a senha imediatamente** (há tela **Trocar
senha** dentro do sistema) e nunca reutilize esta senha.

## Como rodar

Requer apenas PHP instalado (com a extensão PDO SQLite, já incluída nas
instalações comuns).

1. Baixe ou clone este repositório e abra a pasta do projeto no editor.
2. Abra o terminal **dentro da pasta do projeto**.
3. Digite e aperte Enter:

   ```
   php -d upload_max_filesize=12M -d post_max_size=14M -S localhost:8000 index.php
   ```

   (As opções `-d upload_max_filesize=12M -d post_max_size=14M`
   elevam o limite do servidor embutido para aceitar anexos de
   currículo de até 10 MB — sem elas, o padrão do PHP é 2 MB. E o
   `index.php` no final faz o servidor passar pelo sistema antes de
   entregar qualquer arquivo, bloqueando acesso direto a `uploads/`
   e `data/`.)

4. Abra o navegador em **http://localhost:8000**
5. Entre com o login de demonstração acima.
6. Para fechar, volte ao terminal e aperte **Ctrl + C**.

Na primeira abertura, o banco SQLite é criado automaticamente em
`data/curriculos.db`, junto com 3 currículos fictícios de exemplo (marcados
como EXEMPLO) para ver o sistema funcionando. Há um botão para apagar os
exemplos; eles não voltam depois de apagados.

## O que o sistema faz

- **Cadastro de currículo:** nome, telefone/WhatsApp, cargo pretendido
  (Camareira, Auxiliar de cozinha, Auxiliar de limpeza, Auxiliar de
  lavanderia, Recepcionista, Gerente ou Outro), experiência na função,
  mora na cidade da vaga, bairro/cidade, disponibilidade de horário/escala,
  data em que o currículo chegou, observações e status.
- **Status coloridos** do processo seletivo: Recebido, Triagem, Entrevista,
  Aprovada, Não selecionada e Banco de reserva — troca com um toque no cartão.
- **Busca** por nome ou cargo e **filtros** por status e cargo, com botões
  grandes.
- **Cartões grandes**, um currículo por cartão, com borda e selo coloridos
  conforme o status — nada de tabela apertada.
- **Anexo do currículo:** no cadastro e na edição, campo grande para
  anexar o arquivo enviado pela pessoa candidata (PDF, DOC, DOCX, JPG ou
  PNG, até 10 MB, com validação de extensão e tipo real no servidor).
  No cartão, botão **Ver currículo** abre/baixa o anexo; na edição é
  possível trocar ou remover o arquivo, e excluir o cadastro apaga o
  anexo junto. Os arquivos ficam em `uploads/`, com nome aleatório,
  pasta protegida contra acesso direto e download servido apenas após
  o login — nunca por link público.
- **Botão de WhatsApp** em cada cartão, para chamar a pessoa candidata.
- **Editar e excluir** currículo (exclusão com confirmação).
- **Contadores grandes** no topo: total de currículos e quantidade por status.
- **Trocar senha** do usuário logado.

## Acessibilidade visual

A interface foi desenhada para quem tem dificuldade visual com telas cheias:

- Fonte base grande (21px), títulos de 32–36px e contadores com números de 44px.
- Alto contraste (azul-marinho, dourado e branco) e botões grandes e espaçados.
- Poucos campos por tela, rótulos claros e lista em cartões, um item por vez.
- Layout responsivo, utilizável no celular.

## Segurança

- Senhas guardadas com **hash** (`password_hash`/`password_verify`), nunca em
  texto puro.
- Consultas ao banco com **prepared statements** (proteção contra SQL injection).
- Proteção **CSRF** em todos os formulários.
- Saída de dados escapada com `htmlspecialchars`.
- Cookie de sessão `httponly` + `SameSite=Lax` e regeneração do ID de sessão
  após o login.
- Validação no servidor de cargo, status e data.
- **Upload seguro:** só PDF/DOC/DOCX/JPG/PNG até 10 MB, conferindo extensão
  **e** tipo real do arquivo (MIME/`finfo`, assinatura do PDF, estrutura do
  DOCX e da imagem); nome guardado aleatório, nunca o nome enviado; pasta
  `uploads/` com `index.php` 403 e `.htaccess` negando acesso direto e
  execução de PHP; download apenas autenticado, com `nosniff`. Arquivo
  executável (ex.: `.php`) é recusado.
- Pastas `data/` e `uploads/` protegidas contra acesso pelo navegador e
  `.gitignore` bloqueando arquivos de banco (`*.db`, `*.sqlite`) **e os
  currículos anexados** (`uploads/*`, exceto os arquivos de proteção)
  para eles nunca irem ao repositório.
- **Atualização sem perda de dados:** ao abrir uma versão nova sobre um
  banco antigo, as colunas do anexo são criadas automaticamente
  (`ALTER TABLE` apenas se não existirem), preservando registros e a
  senha já trocada.

## LGPD — uso real com dados de candidatos

Currículos contêm dados pessoais. Se este sistema for usado de verdade:

- Colete e guarde os dados com **consentimento** da pessoa candidata e só
  para a finalidade da seleção.
- **Nunca** envie o arquivo do banco (`data/curriculos.db`) nem os
  currículos anexados (pasta `uploads/`) para repositório público, nuvem
  compartilhada ou terceiros. O `.gitignore` já bloqueia os dois, mas
  confira antes de qualquer upload.
- Restrinja o acesso (senha forte e trocada, computador protegido) e faça
  backup em local seguro.
- Apague os currículos quando não forem mais necessários ao processo seletivo.

## Estrutura do projeto

```
index.php            Telas e ações (login, cadastro, busca, status)
includes/db.php      Conexão SQLite, criação das tabelas e dados de exemplo
includes/helpers.php Segurança (CSRF, escape), listas de cargos/status
assets/style.css     Visual acessível: letras grandes e cartões
data/index.php       Proteção da pasta do banco (403 no navegador)
uploads/index.php    Proteção da pasta de anexos (403; download só após login)
uploads/.htaccess    Nega acesso direto/execução na pasta de anexos (Apache)
DESCRICAO-GITHUB.txt Nome, descrição e tags sugeridos para o repositório
CHECKLIST-UPLOAD.txt Passo a passo para subir ao GitHub sem achatar pastas
```

## Tecnologias

PHP, SQLite (PDO), HTML e CSS — sem framework e sem dependências externas.

Autora: Patricia Alves de Almeida.
