<?php
declare(strict_types=1);

/**
 * ATUALIZAÇÕES AUTOMÁTICAS DO BANCO
 * Quando uma nova versão do sistema muda o banco, a mudança é aplicada sozinha
 * no primeiro acesso, sem perder dados. A versão fica em configuracoes.db_versao.
 */
const DB_VERSAO = 4;

function migrar_banco(): void
{
    static $feito = false;
    if ($feito) {
        return;
    }
    $feito = true;
    $v = (int)setting('db_versao', '1');
    if ($v >= DB_VERSAO) {
        return;
    }
    if ($v < 2) {
        migracao_2_historico_orcamentos();
    }
    if ($v < 3) {
        migracao_3_desenvolvimento_sem_cobranca();
    }
    if ($v < 4) {
        migracao_4_seguranca_avisos();
    }
    setting_set('db_versao', (string)DB_VERSAO);
}

function coluna_existe(string $tabela, string $coluna): bool
{
    try {
        q("SELECT $coluna FROM $tabela WHERE 1 = 0");
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** v2: histórico de orçamentos (acréscimo × substituição) */
function migracao_2_historico_orcamentos(): void
{
    $schema = file_get_contents(ROOT . '/sql/schema_' . db_driver() . '.sql');
    if (preg_match('/CREATE TABLE IF NOT EXISTS chamado_orcamentos[^;]*;/', $schema, $m)) {
        db()->exec(rtrim($m[0], ';'));
    }
    if (db_driver() === 'sqlite') {
        db()->exec('CREATE INDEX IF NOT EXISTS idx_orc_chamado ON chamado_orcamentos(chamado_id)');
    }
    if (!coluna_existe('chamados', 'orc_pendente_valor')) {
        db()->exec('ALTER TABLE chamados ADD COLUMN orc_pendente_valor ' . (db_driver() === 'mysql' ? 'DECIMAL(12,2) NULL' : 'REAL NULL'));
    }

    // Converte a classificação antiga de cada chamado em um lançamento do histórico
    $chs = q_all('SELECT * FROM chamados WHERE cobranca IS NOT NULL AND NOT EXISTS (SELECT 1 FROM chamado_orcamentos o WHERE o.chamado_id = chamados.id)');
    foreach ($chs as $c) {
        if ($c['cobranca'] === 'manutencao') {
            q_insert('chamado_orcamentos', [
                'chamado_id' => $c['id'], 'tipo' => 'manutencao', 'modalidade' => 'inicial', 'status' => 'coberto',
                'criado_por' => $c['responsavel_id'], 'criado_em' => $c['atualizado_em'],
                'decidido_em' => $c['atualizado_em'],
            ]);
        } elseif ($c['cobranca'] === 'orcamento') {
            q_insert('chamado_orcamentos', [
                'chamado_id' => $c['id'], 'tipo' => 'orcamento', 'modalidade' => 'inicial',
                'valor' => $c['orc_valor'], 'horas' => $c['orc_horas'], 'prazo' => $c['orc_prazo'],
                'status' => $c['orc_status'] ?: 'pendente', 'justificativa' => $c['orc_justificativa'],
                'criado_por' => $c['responsavel_id'], 'criado_em' => $c['orc_decidido_em'] ?: $c['atualizado_em'],
                'decidido_por' => $c['orc_decidido_por'], 'decidido_em' => $c['orc_decidido_em'],
            ]);
        }
        recalcular_cobranca((int)$c['id']);
    }
}

/** v3: desenvolvimento só com orçamento aprovado ou coberto pela manutenção.
 *  Chamados que estavam "Em desenvolvimento" sem nada valendo voltam para análise da Baliza. */
function migracao_3_desenvolvimento_sem_cobranca(): void
{
    foreach (q_all("SELECT id FROM chamados WHERE status = 'em_desenvolvimento' AND cobranca IS NULL") as $r) {
        q_update('chamados', (int)$r['id'], ['status' => 'em_analise', 'atualizado_em' => agora()]);
        registrar_evento((int)$r['id'], null, 'status',
            'Ajuste automático: o desenvolvimento só é liberado com orçamento aprovado ou coberto pela manutenção. Voltou para análise da Baliza.',
            'em_desenvolvimento', 'em_analise');
    }
}

/** Cria uma tabela usando a definição do arquivo de estrutura (sql/schema_*.sql) */
function criar_tabela_do_schema(string $tabela): void
{
    $schema = file_get_contents(ROOT . '/sql/schema_' . db_driver() . '.sql');
    if (preg_match('/CREATE TABLE IF NOT EXISTS ' . preg_quote($tabela, '/') . '\b[^;]*;/', $schema, $m)) {
        db()->exec(rtrim($m[0], ';'));
    }
    if (db_driver() === 'sqlite' && preg_match_all('/CREATE INDEX IF NOT EXISTS \w+ ON ' . preg_quote($tabela, '/') . '\([^)]*\);/', $schema, $mm)) {
        foreach ($mm[0] as $ix) {
            db()->exec(rtrim($ix, ';'));
        }
    }
}

function adicionar_coluna(string $tabela, string $coluna, string $tipoMysql, string $tipoSqlite): void
{
    if (!coluna_existe($tabela, $coluna)) {
        db()->exec("ALTER TABLE $tabela ADD COLUMN $coluna " . (db_driver() === 'mysql' ? $tipoMysql : $tipoSqlite));
    }
}

/** v4: sessões, fila de e-mails, avisos, senha, "aguardando o solicitante", satisfação */
function migracao_4_seguranca_avisos(): void
{
    adicionar_coluna('usuarios', 'sessao_versao', 'INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
    adicionar_coluna('chamados', 'status_retorno', 'VARCHAR(30) NULL', 'TEXT NULL');
    adicionar_coluna('chamados', 'satisfacao_nota', 'TINYINT UNSIGNED NULL', 'INTEGER NULL');
    adicionar_coluna('chamados', 'satisfacao_comentario', 'TEXT NULL', 'TEXT NULL');
    adicionar_coluna('chamados', 'satisfacao_em', 'DATETIME NULL', 'TEXT NULL');
    adicionar_coluna('chamados', 'satisfacao_por', 'INT UNSIGNED NULL', 'INTEGER NULL');
    criar_tabela_do_schema('email_fila');
    criar_tabela_do_schema('notificacoes');
    criar_tabela_do_schema('senha_tokens');
    // Orçamentos que ficaram "aguardando aprovação" em chamados já cancelados
    foreach (q_all("SELECT DISTINCT o.chamado_id FROM chamado_orcamentos o JOIN chamados c ON c.id = o.chamado_id WHERE o.status = 'pendente' AND c.status = 'cancelado'") as $r) {
        q("UPDATE chamado_orcamentos SET status = 'cancelado' WHERE chamado_id = :c AND status = 'pendente'", ['c' => $r['chamado_id']]);
        recalcular_cobranca((int)$r['chamado_id']);
    }
}
