<?php
// Esta pasta guarda o banco de dados. Ninguém deve abrir pelo navegador.
http_response_code(403);
exit('Acesso negado.');
