<?php
/**
 * SISTEMA GESTÃO DE PARTICIPANTES EMAC 2026
 */

try {
    $pdo = new PDO('sqlite:participantes.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. ESTRUTURA DAS TABELAS
    $pdo->exec("CREATE TABLE IF NOT EXISTS participantes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL, cpf TEXT NOT NULL, rg TEXT, documento_tipo TEXT, 
        endereco TEXT, data_nascimento DATE,
        valor_total DECIMAL(10,2) NOT NULL, valor_pago DECIMAL(10,2) DEFAULT 0.00,
        observacoes_especiais TEXT, arquivo_documento TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pagamentos (
        id INTEGER PRIMARY KEY AUTOINCREMENT, participante_id INTEGER,
        valor_pago DECIMAL(10,2) NOT NULL, metodo TEXT NOT NULL,
        data_pagamento DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (participante_id) REFERENCES participantes(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS log_alteracoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        participante_id INTEGER,
        descricao TEXT,
        data_alteracao DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (participante_id) REFERENCES participantes(id) ON DELETE CASCADE
    )");

    if (!is_dir('uploads')) { mkdir('uploads', 0777, true); }

} catch (PDOException $e) { die("Erro: " . $e->getMessage()); }

// --- FUNÇÃO: BACKUP DO BANCO DE DADOS ---
if (isset($_GET['backup_sistema'])) {
    $arquivo = 'participantes.db';
    if (file_exists($arquivo)) {
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="Backup_EMAC_'.date('d-m-Y').'.db"');
        readfile($arquivo);
        exit;
    }
}

// --- FUNÇÃO: LISTA DE PRESENÇA COMPLETA EM EXCEL ---
if (isset($_GET['gerar_lista'])) {
    $lista = $pdo->query("SELECT nome, data_nascimento, cpf, endereco, observacoes_especiais FROM participantes ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=Lista_Presenca_EMAC_2026.xls');
    
    echo "\xEF\xBB\xBF"; 

    echo "<table border='1'>";
    echo "<tr>
            <th style='background: #5A1C5A; color:white;'>Nome</th>
            <th style='background: #5A1C5A; color:white;'>Idade (Nov/26)</th>
            <th style='background: #5A1C5A; color:white;'>CPF</th>
            <th style='background: #5A1C5A; color:white;'>Endereço</th>
            <th style='background: #5A1C5A; color:white;'>Observações</th>
          </tr>";
          
    foreach($lista as $l) { 
        $idade = calcularIdadeNov2026($l['data_nascimento']);
        echo "<tr>
                <td>{$l['nome']}</td>
                <td>{$idade}</td>
                <td>'{$l['cpf']}'</td>
                <td>{$l['endereco']}</td>
                <td>{$l['observacoes_especiais']}</td>
              </tr>"; 
    }
    echo "</table>";
    exit;
}

// --- FUNÇÃO: RELATÓRIO FINANCEIRO (Cores e Nulidade Corrigidas) ---
if (isset($_GET['relatorio_financeiro'])) {
    $resumo = $pdo->query("SELECT SUM(valor_total) as total, SUM(valor_pago) as pago FROM participantes")->fetch(PDO::FETCH_ASSOC);
    $metodos = $pdo->query("SELECT metodo, SUM(valor_pago) as subtotal FROM pagamentos GROUP BY metodo")->fetchAll(PDO::FETCH_ASSOC);
    
    $total_previsto = $resumo['total'] ?? 0;
    $total_pago = $resumo['pago'] ?? 0;
    $valor_a_receber = $total_previsto - $total_pago;

    echo "<body onload='window.print()'><div style='font-family:sans-serif; padding:30px; border:2px solid #5A1C5A; max-width:600px; margin:auto; border-radius:15px; background:#fff;'>
          <center><h2 style='color:#5A1C5A;'>💰 RELATÓRIO FINANCEIRO EMAC</h2></center><hr style='border:1px solid #FF9A3C;'>
          <p><b>Valor Total Previsto:</b> R$ ".number_format($total_previsto,2,',','.')."</p>
          <p style='color: #2D6A4F; background: #eafff0; padding:10px; border-radius:5px;'><b>✅ Valor Já Recebido:</b> R$ ".number_format($total_pago,2,',','.')."</p>
          <p style='color: #C88080; background: #fff0f0; padding:10px; border-radius:5px;'><b>⏳ Valor a Receber:</b> R$ ".number_format($valor_a_receber,2,',','.')."</p>
          <hr style='border:0.5px solid #eee;'><h4>Entradas Detalhadas por Meio:</h4><ul>";
    foreach($metodos as $m) { 
        $subtotal = $m['subtotal'] ?? 0;
        echo "<li style='border-bottom:1px solid #eee; padding:5px;'>{$m['metodo']}: <b>R$ ".number_format($subtotal,2,',','.')."</b></li>"; 
    }
    echo "</ul></div></body>"; exit;
}

// --- FUNÇÃO DE HISTÓRICO (Cores Atualizadas) ---
if (isset($_GET['historico'])) {
    $id = (int)$_GET['historico'];
    $p = $pdo->query("SELECT nome FROM participantes WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    $pgs = $pdo->query("SELECT * FROM pagamentos WHERE participante_id = $id ORDER BY data_pagamento DESC")->fetchAll(PDO::FETCH_ASSOC);
    $logs = $pdo->query("SELECT * FROM log_alteracoes WHERE participante_id = $id ORDER BY data_alteracao DESC")->fetchAll(PDO::FETCH_ASSOC);
    echo "<div style='max-width:600px; margin:20px auto; font-family:sans-serif; background:#fff; padding:20px; border:1px solid #5A1C5A; border-radius:10px;'>
            <h3 style='color: #5A1C5A;'>🕒 Linha do Tempo: {$p['nome']}</h3>
            <h4 style='color: #4040B1;'>💰 Histórico de Pagamentos</h4>
            <table style='width:100%; border-collapse:collapse; margin-bottom:20px;'>
            <tr style='background: #C88080; color:white;'><th style='padding:8px;text-align:left;'>Data</th><th style='padding:8px;text-align:left;'>Valor</th><th style='padding:8px;text-align:left;'>Método</th></tr>";
    foreach ($pgs as $pg) { echo "<tr><td style='padding:8px;border-bottom:1px solid #eee;'>".date('d/m/Y H:i', strtotime($pg['data_pagamento']))."</td><td style='padding:8px;border-bottom:1px solid #eee;'>R$ ".number_format($pg['valor_pago'],2,',','.')."</td><td style='padding:8px;border-bottom:1px solid #eee;'>{$pg['metodo']}</td></tr>"; }
    echo "</table><h4 style='color: #4040B1;'>📝 Histórico de Alterações</h4><ul style='font-size:0.9em; color: #4040B1;'>";
    foreach ($logs as $log) { echo "<li style='margin-bottom:5px;'><b>".date('d/m/Y H:i', strtotime($log['data_alteracao'])).":</b> {$log['descricao']}</li>"; }
    if(!$logs) echo "<li>Nenhuma alteração registrada.</li>";
    echo "</ul><br><button onclick='window.close()' style='width:100%; background:#5A1C5A; color:white; border:none; padding:10px; border-radius:5px; cursor:pointer;'>Fechar</button></div>";
    exit;
}

// --- FUNÇÃO DE RECIBO (.TXT) ---
if (isset($_GET['recibo'])) {
    $p = $pdo->query("SELECT * FROM participantes WHERE id = " . (int)$_GET['recibo'])->fetch(PDO::FETCH_ASSOC);
    if ($p) {
        $filename = "Recibo_" . str_replace(' ', '_', $p['nome']) . ".txt";
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        echo "========================================\r\n           RECIBO EMAC 2026            \r\n========================================\r\n\r\n";
        echo "Participante: " . $p['nome'] . "\r\nCPF: " . $p['cpf'] . "\r\nData de Emissão: " . date('d/m/Y H:i') . "\r\n\r\n";
        echo "Valor Total do Evento: R$ " . number_format($p['valor_total'], 2, ',', '.') . "\r\nTotal Pago: R$ " . number_format($p['valor_pago'], 2, ',', '.') . "\r\n";
        echo "Saldo Devedor: R$ " . number_format($p['valor_total'] - $p['valor_pago'], 2, ',', '.') . "\r\n\r\n----------------------------------------\r\nAssinatura da Organização\r\n\r\nAgradecemos a sua participação!";
        exit;
    }
}

function calcularIdadeNov2026($data) {
    if (!$data) return "-";
    $nasc = new DateTime($data);
    $evento = new DateTime('2026-11-01');
    return $nasc->diff($evento)->y . " anos";
}

// --- PROCESSAMENTO POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    $nome_arquivo = null;
    if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['arquivo']['name'], PATHINFO_EXTENSION);
        $nome_arquivo = 'doc_' . time() . '.' . $ext;
        move_uploaded_file($_FILES['arquivo']['tmp_name'], 'uploads/' . $nome_arquivo);
    }

    if ($_POST['acao'] == 'cadastrar') {
        $sql = "INSERT INTO participantes (nome, cpf, data_nascimento, valor_total, endereco, observacoes_especiais, arquivo_documento) VALUES (?,?,?,?,?,?,?)";
        $pdo->prepare($sql)->execute([$_POST['nome'], $_POST['cpf'], $_POST['data_nascimento'], $_POST['valor_total'], $_POST['endereco'], $_POST['observacoes_especiais'], $nome_arquivo]);
    } 
    elseif ($_POST['acao'] == 'editar') {
        $id = (int)$_POST['id'];
        $antigo = $pdo->query("SELECT * FROM participantes WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
        $mudancas = [];
        if ($antigo['nome'] != $_POST['nome']) $mudancas[] = "Nome de '{$antigo['nome']}' para '{$_POST['nome']}'";
        if ($antigo['cpf'] != $_POST['cpf']) $mudancas[] = "CPF alterado";
        if ($antigo['valor_total'] != $_POST['valor_total']) $mudancas[] = "Valor Total de R$ {$antigo['valor_total']} para R$ {$_POST['valor_total']}";
        if (!empty($mudancas)) {
            $desc = implode(" | ", $mudancas);
            $pdo->prepare("INSERT INTO log_alteracoes (participante_id, descricao) VALUES (?,?)")->execute([$id, $desc]);
        }
        $sql = "UPDATE participantes SET nome=?, cpf=?, data_nascimento=?, valor_total=?, endereco=?, observacoes_especiais=? WHERE id=?";
        $pdo->prepare($sql)->execute([$_POST['nome'], $_POST['cpf'], $_POST['data_nascimento'], $_POST['valor_total'], $_POST['endereco'], $_POST['observacoes_especiais'], $id]);
    }
    elseif ($_POST['acao'] == 'pagar') {
        $pdo->prepare("INSERT INTO pagamentos (participante_id, valor_pago, metodo) VALUES (?,?,?)")->execute([$_POST['participante_id'], $_POST['valor_adicional'], $_POST['metodo']]);
        $pdo->prepare("UPDATE participantes SET valor_pago = valor_pago + ? WHERE id = ?")->execute([$_POST['valor_adicional'], $_POST['participante_id']]);
    }
    elseif ($_POST['acao'] == 'excluir') {
        $pdo->prepare("DELETE FROM participantes WHERE id = ?")->execute([$_POST['id']]);
    }
    header("Location: index.php"); exit;
}

// --- LÓGICA DE BUSCA E FILTRO ---
$busca = $_GET['busca'] ?? '';
$filtro_status = $_GET['filtro_status'] ?? 'todos';

$query = "SELECT *, (valor_total - valor_pago) AS saldo FROM participantes WHERE 1=1";
$params = [];

if ($busca) {
    $query .= " AND nome LIKE :b";
    $params[':b'] = "%$busca%";
}

if ($filtro_status === 'quitado') {
    $query .= " AND (valor_total - valor_pago) <= 0";
} elseif ($filtro_status === 'devedor') {
    $query .= " AND (valor_total - valor_pago) > 0";
}

$query .= " ORDER BY nome ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$participantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$dados_editar = (isset($_GET['editar'])) ? $pdo->query("SELECT * FROM participantes WHERE id = ".(int)$_GET['editar'])->fetch(PDO::FETCH_ASSOC) : null;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><title>EMAC 2026</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/water.css@2/out/water.css">
    <style>
        :root {
            --brand-primary: #5A1C5A;
            --brand-secondary: #C88080;
            --bg-light: #F8F6F7;
            --field-name: #5A1C5A;
            --field-date: #C88080;
            --field-val: #FF9A3C;
            --field-obs: #4040B1;
        }
        body { background-color: var(--bg-light); color: #2d2a2e; }
        h1 { color: var(--brand-primary); border-bottom: 3px solid var(--field-val); }
        .form-container { background: #fff; padding: 20px; border-radius: 12px; border: 1px solid #e0d5e0; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .input-nome { border: 2px solid var(--field-name) !important; }
        .input-data { border: 2px solid var(--field-date) !important; }
        .input-cpf { border: 2px solid var(--brand-primary) !important; }
        .input-valor { border: 2px solid var(--field-val) !important; }
        .input-obs { border: 2px solid var(--field-obs) !important; }
        .input-file { border: 2px dashed var(--brand-secondary) !important; background: #fffafa; padding: 10px; width: 100%; }
        .nome-link { color: var(--field-obs); text-decoration: none; font-weight: bold; cursor: pointer; }
        .nome-link:hover { text-decoration: underline; color: var(--brand-primary); }
        .btn-acao-top { background: var(--brand-primary); border: none; padding: 5px 15px; margin-bottom: 10px; cursor: pointer; color: white; border-radius: 4px; }
        .quitado { color: #2D6A4F; font-weight: bold; }
        .devedor { color: var(--brand-secondary); font-weight: bold; }
        table { background: white; border-radius: 8px; overflow: hidden; }
        thead { background-color: var(--brand-primary); color: white; }
        thead th { color: white !important; }
        .input-file::file-selector-button { visibility: hidden; width: 0; }
        .input-file::before {
            content: 'Anexar Arquivo'; display: inline-block; background: var(--brand-secondary);
            color: white; border-radius: 4px; padding: 5px 12px; cursor: pointer; font-weight: 700; font-size: 10pt; margin-right: 10px;
        }
    </style>
</head>
<body>

    <h1>
        <img src="logo_emac.png" alt="Logo" style="height: 55px; vertical-align: middle; margin-right: 15px;">
        Gestão de Participantes: EMAC 2026
    </h1>

    <div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
        <a href="?gerar_lista=1"><button class="btn-acao-top">📊 Lista de Participantes (Excel)</button></a>
        <a href="?relatorio_financeiro=1" target="_blank"><button class="btn-acao-top">💰 Relatório Financeiro</button></a>
        <a href="?backup_sistema=1"><button class="btn-acao-top">💾 Fazer Backup dos Dados</button></a>
    </div>

    <div class="form-container">
        <h3 style="color:var(--brand-primary)"><?=$dados_editar?"✏️ Editar Dados":"👤 Novo Cadastro"?></h3>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="acao" value="<?=$dados_editar?'editar':'cadastrar'?>">
            <?php if($dados_editar): ?><input type="hidden" name="id" value="<?=$dados_editar['id']?>"><?php endif; ?>

            <div style="display: grid; grid-template-columns: 1fr 215px; gap: 40px; margin-top: 15px;">
                <div><label>Nome Completo:</label><input type="text" name="nome" class="input-nome" value="<?=$dados_editar['nome']??''?>" required style="width: 100%;"></div>
                <div><label> Data de Nascimento:</label><input type="date" name="data_nascimento" class="input-data" value="<?=$dados_editar['data_nascimento']??''?>" required></div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 215px; gap: 40px; margin-top: 15px;">
                <div><label>Endereço:</label><input type="text" name="endereco" class="input-obs" value="<?=$dados_editar['endereco']??''?>" style="width: 100%;"></div>
                <div><label>CPF:</label><input type="text" name="cpf" class="input-cpf" value="<?=$dados_editar['cpf']??''?>" required></div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 3fr; gap: 15px; margin-top: 15px;">
                <div><label>Valor Total (R$):</label><input type="number" step="0.01" name="valor_total" class="input-valor" value="<?=$dados_editar['valor_total']??''?>" required></div>
                <div><label>Observações:</label><textarea name="observacoes_especiais" class="input-obs" rows="1"><?=$dados_editar['observacoes_especiais']??''?></textarea>
                <div style="margin-top: 15px;"><label>📎 Anexar Documento:</label><input type="file" name="arquivo" class="input-file"></div></div>
            </div>
            <div style="margin-top: 20px;">
                <button type="submit" style="background: var(--brand-primary); color:white; border:none;"><?= $dados_editar ? "Salvar Alterações" : "Cadastrar Participante" ?></button>
                <?php if($dados_editar): ?><a href="index.php"><button type="button" style="background:#999; color:white;">Cancelar</button></a><?php endif; ?>
            </div>
        </form>
    </div>

    <hr>
    
    <form method="GET" style="display: flex; gap: 10px; align-items: flex-end; margin-bottom: 10px;">
        <div style="flex-grow: 1;">
            <label>Pesquisar Nome:</label>
            <input type="text" name="busca" value="<?=$busca?>" placeholder="Digite o nome..." style="margin:0; border:1px solid var(--brand-primary)">
        </div>
        <div>
            <label>Status:</label>
            <select name="filtro_status" style="margin:0; border:1px solid var(--brand-primary)">
                <option value="todos" <?=$filtro_status=='todos'?'selected':''?>>Todos</option>
                <option value="quitado" <?=$filtro_status=='quitado'?'selected':''?>>Quitados</option>
                <option value="devedor" <?=$filtro_status=='devedor'?'selected':''?>>Devedores</option>
            </select>
        </div>
        <button type="submit" style="background:  #999; margin:0;">Filtrar</button>
        <a href="index.php"><button type="button" style="background: #999; margin:0;">Limpar</button></a>
    </form>

    <table>
        <thead>
            <tr><th>Participante</th><th>Doc</th><th>Status</th><th>Ações</th><th>Pagamento</th></tr>
        </thead>
        <tbody>
            <?php foreach ($participantes as $p): ?>
            <tr>
                <td><a href="?historico=<?=$p['id']?>" target="_blank" class="nome-link"><?=$p['nome']?></a><br><small>🎂 <?=calcularIdadeNov2026($p['data_nascimento'])?></small></td>
                <td><?php if($p['arquivo_documento']): ?><a href="uploads/<?=$p['arquivo_documento']?>" target="_blank">📂</a><?php else: ?> - <?php endif; ?></td>
                <td class="<?=$p['saldo']<=0?'quitado':'devedor'?>"><?=($p['saldo']<=0?'✨ QUITADO':'R$ '.number_format($p['saldo'],2,',','.'))?></td>
                <td>
                    <div style="display:flex; gap:8px; align-items: center;">
                        <a href="?editar=<?=$p['id']?>" title="Editar">✏️</a>
                        <a href="?recibo=<?=$p['id']?>" target="_blank" title="Baixar Recibo">📄</a>
                        <form method="POST" onsubmit="return confirm('Excluir?');" style="margin:0;"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?=$p['id']?>"><button type="submit" style="background:none;border:none;padding:0;cursor:pointer">🗑️</button></form>
                    </div>
                </td>
                <td>
                    <?php if($p['saldo'] > 0): ?>
                    <form method="POST" style="margin:0;display:flex;gap:4px;">
                        <input type="hidden" name="acao" value="pagar"><input type="hidden" name="participante_id" value="<?=$p['id']?>">
                        <input type="number" step="0.01" name="valor_adicional" max="<?=$p['saldo']?>" placeholder="R$" required style="width:60px; border:1px solid var(--field-val)">
                        <select name="metodo" required style="width:100px; border:1px solid var(--field-val); padding: 2px;">
                            <option value="Pix">Pix</option><option value="Espécie">Espécie</option><option value="Cartão de Crédito">Cartão</option>
                        </select>
                        <button type="submit" style="background:var(--field-val); border:none; color:white;">✔</button>
                    </form>
                    <?php else: ?> ✅ <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($participantes)): ?>
                <tr><td colspan="5" style="text-align:center;">Nenhum participante encontrado.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>