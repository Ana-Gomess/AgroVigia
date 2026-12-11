<?php
declare(strict_types=1);

function banco(): PDO
{
    $caminho = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'agrovigia.sqlite';
    $pdo = new PDO('sqlite:' . $caminho, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE IF NOT EXISTS animais (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        identificacao TEXT NOT NULL COLLATE NOCASE UNIQUE,
        raca TEXT,
        sexo TEXT CHECK (sexo IS NULL OR sexo IN (\'Macho\', \'Fêmea\')),
        nascimento TEXT,
        observacoes TEXT,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $colunas = $pdo->query('PRAGMA table_info(animais)')->fetchAll();
    if (!in_array('nome', array_column($colunas, 'name'), true)) {
        try { $pdo->exec('ALTER TABLE animais ADD COLUMN nome TEXT'); }
        catch (PDOException $ex) {
            $atuais = $pdo->query('PRAGMA table_info(animais)')->fetchAll();
            if (!in_array('nome', array_column($atuais, 'name'), true)) throw $ex;
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS fotos_referencia (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        animal_id INTEGER NOT NULL REFERENCES animais(id) ON DELETE RESTRICT,
        arquivo TEXT NOT NULL UNIQUE,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ocorrencias (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        animal_id INTEGER NOT NULL REFERENCES animais(id) ON DELETE RESTRICT,
        data_ocorrencia TEXT NOT NULL,
        tipo TEXT NOT NULL CHECK (tipo IN ('Observação', 'Possível ferimento', 'Manejo', 'Outro')),
        descricao TEXT NOT NULL,
        local TEXT,
        status TEXT NOT NULL DEFAULT 'Pendente' CHECK (status IN ('Pendente', 'Verificada')),
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS manejos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        animal_id INTEGER NOT NULL REFERENCES animais(id) ON DELETE RESTRICT,
        tipo TEXT NOT NULL CHECK (tipo IN ('Vacinação', 'Tratamento', 'Pesagem')),
        data_manejo TEXT NOT NULL,
        item TEXT,
        peso_kg REAL,
        observacoes TEXT,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CHECK (peso_kg IS NULL OR peso_kg > 0)
    )");
    $colunasManejo = array_column($pdo->query('PRAGMA table_info(manejos)')->fetchAll(), 'name');
    if (!in_array('lote_id', $colunasManejo, true)) $pdo->exec('ALTER TABLE manejos ADD COLUMN lote_id TEXT');
    $pdo->exec("CREATE TABLE IF NOT EXISTS configuracoes (chave TEXT PRIMARY KEY, valor TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS analises (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        arquivo TEXT NOT NULL,
        quantidade INTEGER NOT NULL,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ocorrencia_analises (
        ocorrencia_id INTEGER PRIMARY KEY REFERENCES ocorrencias(id) ON DELETE RESTRICT,
        analise_id INTEGER NOT NULL UNIQUE REFERENCES analises(id) ON DELETE RESTRICT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS propriedade (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        nome TEXT NOT NULL,
        municipio TEXT,
        estado TEXT,
        observacoes TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS setores (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL COLLATE NOCASE UNIQUE,
        descricao TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cameras (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        setor_id INTEGER NOT NULL REFERENCES setores(id) ON DELETE RESTRICT,
        nome TEXT NOT NULL,
        localizacao TEXT NOT NULL,
        latitude REAL,
        longitude REAL,
        observacoes TEXT,
        CHECK ((latitude IS NULL AND longitude IS NULL) OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)),
        UNIQUE(setor_id, nome)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS videos_camera (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        setor_id INTEGER NOT NULL REFERENCES setores(id) ON DELETE RESTRICT,
        camera_id INTEGER REFERENCES cameras(id) ON DELETE SET NULL,
        arquivo TEXT NOT NULL UNIQUE,
        legenda TEXT,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS imagens_cameras (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        setor_id INTEGER NOT NULL REFERENCES setores(id) ON DELETE RESTRICT,
        camera_id INTEGER REFERENCES cameras(id) ON DELETE SET NULL,
        arquivo TEXT NOT NULL UNIQUE,
        legenda TEXT,
        quantidade_bovinos INTEGER CHECK (quantidade_bovinos IS NULL OR quantidade_bovinos >= 0),
        erro_analise TEXT,
        analisado_em TEXT,
        video_id INTEGER REFERENCES videos_camera(id) ON DELETE SET NULL,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $colunasImagens = $pdo->query('PRAGMA table_info(imagens_cameras)')->fetchAll();
    foreach (['quantidade_bovinos'=>'INTEGER','erro_analise'=>'TEXT','analisado_em'=>'TEXT','video_id'=>'INTEGER REFERENCES videos_camera(id) ON DELETE SET NULL'] as $coluna=>$tipo) {
        if (!in_array($coluna, array_column($colunasImagens, 'name'), true)) $pdo->exec("ALTER TABLE imagens_cameras ADD COLUMN $coluna $tipo");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS alertas_camera (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        imagem_id INTEGER NOT NULL UNIQUE REFERENCES imagens_cameras(id) ON DELETE CASCADE,
        status TEXT NOT NULL DEFAULT 'Pendente' CHECK (status IN ('Pendente', 'Verificada')),
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ocorrencia_imagens_cameras (
        ocorrencia_id INTEGER PRIMARY KEY REFERENCES ocorrencias(id) ON DELETE CASCADE,
        imagem_id INTEGER REFERENCES imagens_cameras(id) ON DELETE SET NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS offline_sync (
        id TEXT PRIMARY KEY,
        resposta TEXT NOT NULL,
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS alertas_sinteticos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tipo TEXT NOT NULL CHECK(tipo IN ('ferida','termica')),
        exemplo INTEGER NOT NULL,
        setor_id INTEGER REFERENCES setores(id) ON DELETE SET NULL,
        animal_id INTEGER REFERENCES animais(id) ON DELETE SET NULL,
        resultado TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'Pendente',
        criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $colunasSaude = array_column($pdo->query('PRAGMA table_info(alertas_sinteticos)')->fetchAll(), 'name');
    foreach ([
        'video_id' => 'INTEGER REFERENCES videos_camera(id) ON DELETE SET NULL',
        'imagem_id' => 'INTEGER REFERENCES imagens_cameras(id) ON DELETE SET NULL',
        'segundo_video' => 'REAL',
        'arquivo_demo' => 'TEXT'
    ] as $coluna => $tipo) {
        if (!in_array($coluna, $colunasSaude, true)) {
            $pdo->exec("ALTER TABLE alertas_sinteticos ADD COLUMN $coluna $tipo");
        }
    }
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS alerta_saude_video_pendente
        ON alertas_sinteticos(video_id, animal_id, tipo, exemplo) WHERE status='Pendente' AND video_id IS NOT NULL");
    return $pdo;
}
