<?php
/**
 * Plugin Name:       Missas de Natal e Ano Novo (Grupo Perussi)
 * Plugin URI:        https://grupoperussi.cloud
 * Description:       Formulário para as paróquias cadastrarem os horários das Missas de Natal e Ano Novo (24/12, 25/12, 31/12 e 01/01), com cidade/estado automático via IBGE, e página de exibição em ordem alfabética de paróquia e cidade.
 * Version:           1.4.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Grupo Perussi
 * Author URI:        https://grupoperussi.cloud
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       missas-natal-grupo-perussi
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MNATAL_GP_VERSION', '1.4.4');
define('MNATAL_GP_TZ', 'America/Sao_Paulo'); // Brasília, UTC-3

/* ------------------------------------------------------------------ */
/*  Ano do ciclo: Natal do ano atual, Ano Novo do ano seguinte         */
/* ------------------------------------------------------------------ */

function mnatal_gp_ano_atual() {
    try {
        $now = new DateTime('now', new DateTimeZone(MNATAL_GP_TZ));
    } catch (Exception $e) {
        $now = new DateTime('now');
    }
    return (int) $now->format('Y');
}

function mnatal_gp_datas() {
    $ano = mnatal_gp_ano_atual();
    return array(
        'missa_24' => array('rotulo' => 'Missa de 24/12/' . $ano, 'curto' => '24/12/' . $ano),
        'missa_25' => array('rotulo' => 'Missa de 25/12/' . $ano, 'curto' => '25/12/' . $ano),
        'missa_31' => array('rotulo' => 'Missa de 31/12/' . $ano, 'curto' => '31/12/' . $ano),
        'missa_01' => array('rotulo' => 'Missa de 01/01/' . ($ano + 1), 'curto' => '01/01/' . ($ano + 1)),
    );
}

function mnatal_gp_ufs() {
    return array(
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas',
        'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
        'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão',
        'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
        'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco',
        'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
        'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima',
        'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe',
        'TO' => 'Tocantins',
    );
}

function mnatal_gp_tipos() {
    return array('Santuário', 'Paróquia', 'Capela', 'Novas Comunidades');
}

/* Foranias cadastradas nas configurações, uma por linha */
function mnatal_gp_foranias() {
    $options = mnatal_gp_get_options();
    $linhas = preg_split('/\r\n|\r|\n/', (string) $options['foranias']);
    $foranias = array();
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha !== '' && !in_array($linha, $foranias, true)) {
            $foranias[] = $linha;
        }
    }
    return $foranias;
}

/* Validador anti-robô: conta matemática simples, conferida no servidor */
function mnatal_gp_captcha_gerar() {
    $a = wp_rand(2, 9);
    $b = wp_rand(2, 9);
    $tempo = time();
    $token = hash_hmac('sha256', ($a + $b) . '|' . $tempo, wp_salt());
    return array('a' => $a, 'b' => $b, 'tempo' => $tempo, 'token' => $token);
}

function mnatal_gp_captcha_validar() {
    $resposta = isset($_POST['mnatal_captcha']) ? intval($_POST['mnatal_captcha']) : null;
    $tempo = isset($_POST['mnatal_captcha_tempo']) ? intval($_POST['mnatal_captcha_tempo']) : 0;
    $token = isset($_POST['mnatal_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['mnatal_captcha_token'])) : '';
    if ($resposta === null || $tempo <= 0 || $token === '') {
        return false;
    }
    if (time() - $tempo > 30 * MINUTE_IN_SECONDS) {
        return false; // conta vencida, recarregar a página gera outra
    }
    $esperado = hash_hmac('sha256', $resposta . '|' . $tempo, wp_salt());
    return hash_equals($esperado, $token);
}

/* ------------------------------------------------------------------ */
/*  Opções                                                             */
/* ------------------------------------------------------------------ */

function mnatal_gp_get_options() {
    $defaults = array(
        'moderacao' => 0, // 0 = publica na hora; 1 = aguarda aprovação
        'uf_padrao' => 'SP',
        'whatsapp_ativo'  => 0,
        'whatsapp_numero' => '', // número que recebe o aviso, com DDD
        'whatsapp_token'  => '', // token Bearer da API do CRM Grupo Perussi
        'whatsapp_endpoint' => 'https://atendimento.grupoperussi.cloud/backend/api/messages/send',
        'whatsapp_webhook' => '', // opcional: URL que recebe POST com os dados
        'foranias' => '', // uma forania por linha, opções do formulário
        'url_exibicao' => '', // opcional: link da página de exibição (vazio = detectar)
        'emails_aviso' => '', // e-mails que recebem o aviso, separados por vírgula
    );
    $saved = get_option('mnatal_gp_options', array());
    if (!is_array($saved)) {
        $saved = array();
    }
    return wp_parse_args($saved, $defaults);
}

/* ------------------------------------------------------------------ */
/*  Tipo de conteúdo: cadastros das paróquias                          */
/* ------------------------------------------------------------------ */

add_action('init', function () {
    register_post_type('missa_natal', array(
        'labels' => array(
            'name'          => 'Missas de Natal e Ano Novo',
            'singular_name' => 'Cadastro de paróquia',
            'menu_name'     => 'Missas de Natal',
            'add_new_item'  => 'Adicionar cadastro',
            'edit_item'     => 'Editar cadastro',
            'search_items'  => 'Buscar paróquia',
            'not_found'     => 'Nenhum cadastro encontrado',
        ),
        'public'            => false,
        'show_ui'           => true,
        'show_in_menu'      => true,
        'menu_icon'         => 'dashicons-calendar-alt',
        'supports'          => array('title'),
        'capability_type'   => 'post',
        'map_meta_cap'      => true,
    ));
});

/* Meta box no admin */
add_action('add_meta_boxes', function () {
    add_meta_box('mnatal_gp_dados', 'Dados da paróquia', 'mnatal_gp_meta_box', 'missa_natal', 'normal', 'high');
});

function mnatal_gp_meta_box($post) {
    wp_nonce_field('mnatal_gp_salvar', 'mnatal_gp_nonce');
    $forania = get_post_meta($post->ID, '_mnatal_forania', true);
    $tipo = get_post_meta($post->ID, '_mnatal_tipo', true);
    $cidade = get_post_meta($post->ID, '_mnatal_cidade', true);
    $uf = get_post_meta($post->ID, '_mnatal_uf', true);
    $obs = get_post_meta($post->ID, '_mnatal_obs', true);
    ?>
    <p>
        <label><strong>Forania</strong><br>
            <select name="mnatal_forania">
                <option value="">Selecione</option>
                <?php foreach (mnatal_gp_foranias() as $opcao_forania) : ?>
                    <option value="<?php echo esc_attr($opcao_forania); ?>" <?php selected($forania, $opcao_forania); ?>><?php echo esc_html($opcao_forania); ?></option>
                <?php endforeach; ?>
                <?php if ($forania !== '' && !in_array($forania, mnatal_gp_foranias(), true)) : ?>
                    <option value="<?php echo esc_attr($forania); ?>" selected><?php echo esc_html($forania); ?></option>
                <?php endif; ?>
            </select>
        </label>
    </p>
    <p>
        <label><strong>Tipo de cadastro</strong><br>
            <select name="mnatal_tipo">
                <?php foreach (mnatal_gp_tipos() as $opcao_tipo) : ?>
                    <option value="<?php echo esc_attr($opcao_tipo); ?>" <?php selected($tipo, $opcao_tipo); ?>><?php echo esc_html($opcao_tipo); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </p>
    <p>
        <label><strong>Cidade</strong><br>
            <input type="text" name="mnatal_cidade" value="<?php echo esc_attr($cidade); ?>" class="widefat">
        </label>
    </p>
    <p>
        <label><strong>Estado (UF)</strong><br>
            <select name="mnatal_uf">
                <?php foreach (mnatal_gp_ufs() as $sigla => $nome) : ?>
                    <option value="<?php echo esc_attr($sigla); ?>" <?php selected($uf, $sigla); ?>><?php echo esc_html($sigla . ' — ' . $nome); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </p>
    <?php foreach (mnatal_gp_datas() as $chave => $data) : ?>
    <p>
        <label><strong>Horário da <?php echo esc_html($data['rotulo']); ?></strong><br>
            <input type="text" name="mnatal_<?php echo esc_attr($chave); ?>"
                   value="<?php echo esc_attr(get_post_meta($post->ID, '_mnatal_' . $chave, true)); ?>"
                   class="widefat" placeholder="Ex.: 19h30 ou 18h e 20h">
        </label>
    </p>
    <?php endforeach; ?>
    <p>
        <label><strong>Telefone de contato (para os fiéis tirarem dúvidas — aparece na página)</strong><br>
            <input type="text" name="mnatal_telefone_contato" value="<?php echo esc_attr(get_post_meta($post->ID, '_mnatal_telefone_contato', true)); ?>" class="widefat">
        </label>
    </p>
    <p>
        <label><strong>Quem cadastrou — nome (controle, não aparece na página)</strong><br>
            <input type="text" name="mnatal_resp_nome" value="<?php echo esc_attr(get_post_meta($post->ID, '_mnatal_resp_nome', true)); ?>" class="widefat">
        </label>
    </p>
    <p>
        <label><strong>Quem cadastrou — e-mail (controle)</strong><br>
            <input type="text" name="mnatal_resp_email" value="<?php echo esc_attr(get_post_meta($post->ID, '_mnatal_resp_email', true)); ?>" class="widefat">
        </label>
    </p>
    <p>
        <label><strong>Quem cadastrou — telefone (controle)</strong><br>
            <input type="text" name="mnatal_resp_telefone" value="<?php echo esc_attr(get_post_meta($post->ID, '_mnatal_resp_telefone', true)); ?>" class="widefat">
        </label>
    </p>
    <p>
        <label><strong>Observações</strong><br>
            <textarea name="mnatal_obs" rows="3" class="widefat"><?php echo esc_textarea($obs); ?></textarea>
        </label>
    </p>
    <?php
}

add_action('save_post_missa_natal', function ($post_id) {
    if (!isset($_POST['mnatal_gp_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mnatal_gp_nonce'])), 'mnatal_gp_salvar')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    $campos = array('forania', 'tipo', 'cidade', 'uf', 'missa_24', 'missa_25', 'missa_31', 'missa_01', 'obs', 'telefone_contato', 'resp_nome', 'resp_email', 'resp_telefone');
    foreach ($campos as $campo) {
        if (isset($_POST['mnatal_' . $campo])) {
            update_post_meta($post_id, '_mnatal_' . $campo, sanitize_text_field(wp_unslash($_POST['mnatal_' . $campo])));
        }
    }
    if (!get_post_meta($post_id, '_mnatal_ano', true)) {
        update_post_meta($post_id, '_mnatal_ano', mnatal_gp_ano_atual());
    }
});

/* Colunas na lista do admin */
add_filter('manage_missa_natal_posts_columns', function ($columns) {
    return array(
        'cb'        => $columns['cb'],
        'title'     => 'Nome',
        'mnatal_forania' => 'Forania',
        'mnatal_tipo' => 'Tipo',
        'mnatal_cidade' => 'Cidade/UF',
        'mnatal_resp' => 'Quem cadastrou',
        'mnatal_horarios' => 'Horários',
        'date'      => 'Cadastrado em',
    );
});

add_action('manage_missa_natal_posts_custom_column', function ($column, $post_id) {
    if ($column === 'mnatal_forania') {
        echo esc_html(get_post_meta($post_id, '_mnatal_forania', true));
    }
    if ($column === 'mnatal_tipo') {
        echo esc_html(get_post_meta($post_id, '_mnatal_tipo', true));
    }
    if ($column === 'mnatal_resp') {
        $nome = get_post_meta($post_id, '_mnatal_resp_nome', true);
        $email = get_post_meta($post_id, '_mnatal_resp_email', true);
        $fone = get_post_meta($post_id, '_mnatal_resp_telefone', true);
        echo esc_html(trim($nome . ' · ' . $email . ' · ' . $fone, ' ·'));
    }
    if ($column === 'mnatal_cidade') {
        echo esc_html(get_post_meta($post_id, '_mnatal_cidade', true) . '/' . get_post_meta($post_id, '_mnatal_uf', true));
    }
    if ($column === 'mnatal_horarios') {
        $partes = array();
        foreach (mnatal_gp_datas() as $chave => $data) {
            $hora = get_post_meta($post_id, '_mnatal_' . $chave, true);
            if ($hora !== '') {
                $partes[] = $data['curto'] . ': ' . $hora;
            }
        }
        echo esc_html(implode(' · ', $partes));
    }
}, 10, 2);

/* ------------------------------------------------------------------ */
/*  Cidades via IBGE (AJAX, com cache)                                 */
/* ------------------------------------------------------------------ */

add_action('wp_ajax_mnatal_gp_cidades', 'mnatal_gp_ajax_cidades');
add_action('wp_ajax_nopriv_mnatal_gp_cidades', 'mnatal_gp_ajax_cidades');

function mnatal_gp_ajax_cidades() {
    check_ajax_referer('mnatal_gp_form', 'nonce');
    $uf = isset($_GET['uf']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['uf']))) : 'SP';
    if (!array_key_exists($uf, mnatal_gp_ufs())) {
        wp_send_json_error(array('message' => 'UF inválida'), 400);
    }

    $key = 'mnatal_gp_cidades_' . $uf;
    $cidades = get_transient($key);
    if (!is_array($cidades)) {
        $url = 'https://servicodados.ibge.gov.br/api/v1/localidades/estados/' . $uf . '/municipios?orderBy=nome';
        $response = wp_remote_get($url, array(
            'timeout'    => 15,
            'user-agent' => 'WordPress/Missas-Natal-Grupo-Perussi',
            'headers'    => array('Accept' => 'application/json'),
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            wp_send_json_error(array('message' => 'Não foi possível consultar o IBGE'), 502);
        }
        $dados = json_decode(wp_remote_retrieve_body($response), true);
        $cidades = array();
        if (is_array($dados)) {
            foreach ($dados as $municipio) {
                if (!empty($municipio['nome'])) {
                    $cidades[] = $municipio['nome'];
                }
            }
        }
        if (empty($cidades)) {
            wp_send_json_error(array('message' => 'Nenhuma cidade retornada pelo IBGE'), 502);
        }
        set_transient($key, $cidades, 30 * DAY_IN_SECONDS);
    }

    wp_send_json_success(array('uf' => $uf, 'cidades' => $cidades));
}

/* ------------------------------------------------------------------ */
/*  Página do formulário fora dos buscadores (noindex)                 */
/* ------------------------------------------------------------------ */

add_filter('wp_robots', function ($robots) {
    if (is_singular()) {
        $post = get_post();
        if ($post && (has_shortcode($post->post_content, 'missas_natal_formulario')
            || has_shortcode($post->post_content, 'missas_de_natal_formulario'))) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
            unset($robots['index'], $robots['follow']);
        }
    }
    return $robots;
});

/* ------------------------------------------------------------------ */
/*  Assets                                                             */
/* ------------------------------------------------------------------ */

function mnatal_gp_enqueue_assets() {
    wp_enqueue_style(
        'missas-natal-gp',
        plugins_url('assets/css/style.css', __FILE__),
        array(),
        MNATAL_GP_VERSION
    );
    wp_enqueue_script(
        'missas-natal-gp',
        plugins_url('assets/js/script.js', __FILE__),
        array(),
        MNATAL_GP_VERSION,
        true
    );
    wp_localize_script('missas-natal-gp', 'mnatalGp', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('mnatal_gp_form'),
    ));
}

/* ------------------------------------------------------------------ */
/*  Aviso por WhatsApp (API do CRM Grupo Perussi + webhook opcional)   */
/* ------------------------------------------------------------------ */

/* Normaliza telefone brasileiro para 55 + DDD + número, sem duplicar o 55
   quando o navegador preenche "+55 (17) 99999-9999" ou "555517999999999". */
function mnatal_gp_normalizar_telefone_br($telefone) {
    $numero = preg_replace('/[^0-9]/', '', (string) $telefone);
    $numero = ltrim($numero, '0'); // zero de operadora/tronco
    // Remove 55 repetido: enquanto sobrar número válido sem um dos 55.
    while (strpos($numero, '55') === 0 && strlen($numero) > 13) {
        $numero = substr($numero, 2);
    }
    if (strlen($numero) === 10 || strlen($numero) === 11) {
        $numero = '55' . $numero; // só DDD + número: acrescenta o país
    }
    return $numero;
}

function mnatal_gp_whatsapp_enviar($mensagem) {
    $options = mnatal_gp_get_options();
    if (empty($options['whatsapp_ativo'])) {
        return false;
    }
    $enviou = false;

    $numero = mnatal_gp_normalizar_telefone_br($options['whatsapp_numero']);
    $token = trim((string) $options['whatsapp_token']);
    $endpoint = trim((string) $options['whatsapp_endpoint']);
    if ($numero !== '' && $token !== '' && $endpoint !== '') {
        $resposta = wp_remote_post($endpoint, array(
            'timeout'  => 15,
            'blocking' => false,
            'headers'  => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ),
            'body' => wp_json_encode(array(
                'number'      => $numero,
                'contactName' => 'Arquidiocese — Missas de Natal',
                'body'        => $mensagem,
            )),
        ));
        $enviou = !is_wp_error($resposta);
    }

    if (!empty($options['whatsapp_webhook'])) {
        wp_remote_post(esc_url_raw($options['whatsapp_webhook']), array(
            'timeout'  => 10,
            'blocking' => false,
            'headers'  => array('Content-Type' => 'application/json'),
            'body'     => wp_json_encode(array(
                'evento'   => 'missas_natal_cadastro',
                'mensagem' => $mensagem,
                'site'     => home_url('/'),
            )),
        ));
        $enviou = true;
    }
    return $enviou;
}

/* Link da página de exibição: o cadastrado nas configurações ou a
   primeira página publicada que tiver o shortcode [missas_natal]. */
function mnatal_gp_url_exibicao() {
    $options = mnatal_gp_get_options();
    if (!empty($options['url_exibicao'])) {
        return $options['url_exibicao'];
    }
    $paginas = get_posts(array(
        'post_type'      => array('page', 'post'),
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        's'              => 'missas_natal',
    ));
    foreach ($paginas as $pagina) {
        if (has_shortcode($pagina->post_content, 'missas_natal')
            || has_shortcode($pagina->post_content, 'missas_de_natal')) {
            return get_permalink($pagina);
        }
    }
    return home_url('/');
}

function mnatal_gp_whatsapp_avisar($dados) {
    try {
        $agora = new DateTime('now', new DateTimeZone(MNATAL_GP_TZ));
        $quando = $agora->format('d/m/Y \à\s H:i');
    } catch (Exception $e) {
        $quando = date_i18n('d/m/Y H:i');
    }

    $linhas = array();
    $linhas[] = '*' . ($dados['atualizado'] ? 'Cadastro atualizado' : 'Novo cadastro')
        . ' — Missas de Natal e Ano Novo*';
    $linhas[] = 'Recebido em ' . $quando . ' (horário de Brasília)';
    $linhas[] = '';
    $linhas[] = '*Prévia do cadastro:*';
    if (!empty($dados['forania'])) {
        $linhas[] = 'Forania: ' . $dados['forania'];
    }
    $linhas[] = 'Tipo: ' . $dados['tipo'];
    $linhas[] = 'Nome: ' . $dados['paroquia'];
    $linhas[] = 'Cidade/Estado: ' . $dados['cidade'] . '/' . $dados['uf'];
    foreach (mnatal_gp_datas() as $chave => $data) {
        $hora = !empty($dados['horarios'][$chave]) ? $dados['horarios'][$chave] : '—';
        $linhas[] = $data['rotulo'] . ': ' . $hora;
    }
    if (!empty($dados['telefone_contato'])) {
        $linhas[] = 'Telefone de contato para dúvidas: ' . $dados['telefone_contato'];
    }
    if (!empty($dados['obs'])) {
        $linhas[] = 'Observações: ' . $dados['obs'];
    }
    $linhas[] = '';
    $linhas[] = '*Quem cadastrou (controle):*';
    $linhas[] = 'Nome: ' . $dados['resp_nome'];
    $linhas[] = 'E-mail: ' . $dados['resp_email'];
    $linhas[] = 'Telefone: ' . $dados['resp_telefone'];
    $linhas[] = '';
    $linhas[] = $dados['status'] === 'pending'
        ? 'Situação: aguardando aprovação no painel.'
        : 'Situação: já publicado na página.';
    $linhas[] = 'Ver na página de exibição: ' . mnatal_gp_url_exibicao();
    $mensagem = implode("\n", $linhas);
    mnatal_gp_whatsapp_enviar($mensagem);
    mnatal_gp_email_avisar($dados, $mensagem);
}

/* Aviso por e-mail, para uma ou mais pessoas monitorarem */
function mnatal_gp_emails_aviso() {
    $options = mnatal_gp_get_options();
    $partes = preg_split('/[,;\s]+/', (string) $options['emails_aviso']);
    $emails = array();
    foreach ($partes as $parte) {
        $email = sanitize_email(trim($parte));
        if ($email !== '' && is_email($email) && !in_array($email, $emails, true)) {
            $emails[] = $email;
        }
    }
    return $emails;
}

function mnatal_gp_email_avisar($dados, $mensagem) {
    $emails = mnatal_gp_emails_aviso();
    if (empty($emails)) {
        return false;
    }
    $assunto = ($dados['atualizado'] ? 'Cadastro atualizado' : 'Novo cadastro')
        . ' — Missas de Natal e Ano Novo: ' . $dados['paroquia']
        . ' (' . $dados['cidade'] . '/' . $dados['uf'] . ')';
    $corpo = str_replace('*', '', $mensagem)
        . "\n\n—\nPlugin Missas de Natal e Ano Novo, feito por Grupo Perussi (grupoperussi.cloud)";
    return wp_mail($emails, $assunto, $corpo);
}

/* Botão de teste nas configurações */
add_action('admin_post_mnatal_gp_whatsapp_teste', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Sem permissão.');
    }
    check_admin_referer('mnatal_gp_whatsapp_teste');
    $ok = mnatal_gp_whatsapp_enviar('Teste do plugin Missas de Natal e Ano Novo (Grupo Perussi): o aviso por WhatsApp está funcionando.');
    wp_safe_redirect(add_query_arg(
        'mnatal_whatsapp_teste', $ok ? 'ok' : 'erro',
        admin_url('edit.php?post_type=missa_natal&page=missas-natal-gp')
    ));
    exit;
});

add_action('admin_post_mnatal_gp_email_teste', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Sem permissão.');
    }
    check_admin_referer('mnatal_gp_email_teste');
    $emails = mnatal_gp_emails_aviso();
    $ok = !empty($emails) && wp_mail(
        $emails,
        'Teste — Missas de Natal e Ano Novo',
        "Teste do plugin Missas de Natal e Ano Novo (Grupo Perussi): o aviso por e-mail está funcionando.\n\n—\nFeito por Grupo Perussi (grupoperussi.cloud)"
    );
    wp_safe_redirect(add_query_arg(
        'mnatal_email_teste', $ok ? 'ok' : 'erro',
        admin_url('edit.php?post_type=missa_natal&page=missas-natal-gp')
    ));
    exit;
});

/* ------------------------------------------------------------------ */
/*  Formulário de cadastro — [missas_natal_formulario]                 */
/* ------------------------------------------------------------------ */

function mnatal_gp_processar_envio() {
    if (!isset($_POST['mnatal_gp_enviar'])) {
        return null;
    }
    if (!isset($_POST['mnatal_gp_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mnatal_gp_nonce'])), 'mnatal_gp_form')) {
        return array('erro' => 'Sessão expirada. Recarregue a página e tente novamente.');
    }
    // Anti-spam simples: campo invisível que só robô preenche.
    if (!empty($_POST['mnatal_site'])) {
        return array('erro' => 'Não foi possível enviar o cadastro.');
    }
    if (!mnatal_gp_captcha_validar()) {
        return array('erro' => 'A conta de verificação não confere. Confira o resultado e tente novamente.');
    }

    $paroquia = isset($_POST['mnatal_paroquia']) ? sanitize_text_field(wp_unslash($_POST['mnatal_paroquia'])) : '';
    $forania = isset($_POST['mnatal_forania']) ? sanitize_text_field(wp_unslash($_POST['mnatal_forania'])) : '';
    $tipo = isset($_POST['mnatal_tipo']) ? sanitize_text_field(wp_unslash($_POST['mnatal_tipo'])) : '';
    $telefone_contato = isset($_POST['mnatal_telefone_contato']) ? sanitize_text_field(wp_unslash($_POST['mnatal_telefone_contato'])) : '';
    $resp_nome = isset($_POST['mnatal_resp_nome']) ? sanitize_text_field(wp_unslash($_POST['mnatal_resp_nome'])) : '';
    $resp_email = isset($_POST['mnatal_resp_email']) ? sanitize_email(wp_unslash($_POST['mnatal_resp_email'])) : '';
    $resp_telefone = isset($_POST['mnatal_resp_telefone']) ? sanitize_text_field(wp_unslash($_POST['mnatal_resp_telefone'])) : '';
    $cidade = isset($_POST['mnatal_cidade']) ? sanitize_text_field(wp_unslash($_POST['mnatal_cidade'])) : '';
    $uf = isset($_POST['mnatal_uf']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['mnatal_uf']))) : '';
    $obs = isset($_POST['mnatal_obs']) ? sanitize_textarea_field(wp_unslash($_POST['mnatal_obs'])) : '';

    $horarios = array();
    foreach (array_keys(mnatal_gp_datas()) as $chave) {
        $horarios[$chave] = isset($_POST['mnatal_' . $chave])
            ? sanitize_text_field(wp_unslash($_POST['mnatal_' . $chave])) : '';
    }

    if ($paroquia === '' || $cidade === '' || !array_key_exists($uf, mnatal_gp_ufs())) {
        return array('erro' => 'Preencha o nome, a cidade e o estado.');
    }
    $foranias = mnatal_gp_foranias();
    if (!empty($foranias) && !in_array($forania, $foranias, true)) {
        return array('erro' => 'Selecione a Forania.');
    }
    if (!in_array($tipo, mnatal_gp_tipos(), true)) {
        return array('erro' => 'Selecione se o cadastro é de Santuário, Paróquia, Capela ou Novas Comunidades.');
    }
    if ($resp_nome === '' || $resp_telefone === '' || !is_email($resp_email)) {
        return array('erro' => 'Preencha seu nome, um e-mail válido e seu telefone, para controle da Arquidiocese.');
    }
    if (implode('', $horarios) === '') {
        return array('erro' => 'Informe pelo menos um horário de Missa.');
    }

    $ano = mnatal_gp_ano_atual();
    $options = mnatal_gp_get_options();
    $status = !empty($options['moderacao']) ? 'pending' : 'publish';

    // Se a mesma paróquia/cidade já cadastrou neste ciclo, atualiza o
    // cadastro existente em vez de duplicar.
    $existentes = get_posts(array(
        'post_type'      => 'missa_natal',
        'post_status'    => array('publish', 'pending', 'draft'),
        'posts_per_page' => 1,
        'title'          => $paroquia,
        'meta_query'     => array(
            array('key' => '_mnatal_cidade', 'value' => $cidade),
            array('key' => '_mnatal_uf', 'value' => $uf),
            array('key' => '_mnatal_ano', 'value' => $ano),
        ),
    ));

    if (!empty($existentes)) {
        $post_id = $existentes[0]->ID;
        wp_update_post(array('ID' => $post_id, 'post_status' => $status));
        $atualizado = true;
    } else {
        $post_id = wp_insert_post(array(
            'post_type'   => 'missa_natal',
            'post_title'  => $paroquia,
            'post_status' => $status,
        ), true);
        if (is_wp_error($post_id)) {
            return array('erro' => 'Não foi possível salvar o cadastro. Tente novamente.');
        }
        $atualizado = false;
    }

    update_post_meta($post_id, '_mnatal_forania', $forania);
    update_post_meta($post_id, '_mnatal_tipo', $tipo);
    update_post_meta($post_id, '_mnatal_telefone_contato', $telefone_contato);
    update_post_meta($post_id, '_mnatal_resp_nome', $resp_nome);
    update_post_meta($post_id, '_mnatal_resp_email', $resp_email);
    update_post_meta($post_id, '_mnatal_resp_telefone', $resp_telefone);
    update_post_meta($post_id, '_mnatal_cidade', $cidade);
    update_post_meta($post_id, '_mnatal_uf', $uf);
    update_post_meta($post_id, '_mnatal_obs', $obs);
    update_post_meta($post_id, '_mnatal_ano', $ano);
    foreach ($horarios as $chave => $hora) {
        update_post_meta($post_id, '_mnatal_' . $chave, $hora);
    }

    mnatal_gp_whatsapp_avisar(array(
        'atualizado' => $atualizado,
        'status'     => $status,
        'forania'    => $forania,
        'tipo'       => $tipo,
        'paroquia'   => $paroquia,
        'cidade'     => $cidade,
        'uf'         => $uf,
        'horarios'   => $horarios,
        'telefone_contato' => $telefone_contato,
        'obs'        => $obs,
        'resp_nome'  => $resp_nome,
        'resp_email' => $resp_email,
        'resp_telefone' => $resp_telefone,
    ));

    if ($status === 'pending') {
        return array('sucesso' => 'Cadastro recebido! Ele aparecerá na página após a aprovação da Arquidiocese. Obrigado.');
    }
    return array('sucesso' => $atualizado
        ? 'Cadastro atualizado com sucesso. Obrigado!'
        : 'Cadastro enviado com sucesso. Obrigado!');
}

function mnatal_gp_render_formulario($atts = array()) {
    mnatal_gp_enqueue_assets();
    $resultado = mnatal_gp_processar_envio();
    $options = mnatal_gp_get_options();
    $uf_padrao = array_key_exists($options['uf_padrao'], mnatal_gp_ufs()) ? $options['uf_padrao'] : 'SP';
    $ano = mnatal_gp_ano_atual();

    // Mantém o que foi digitado se houver erro.
    $valor = function ($campo) {
        return isset($_POST['mnatal_' . $campo]) ? sanitize_text_field(wp_unslash($_POST['mnatal_' . $campo])) : '';
    };

    $url_atual = get_permalink() ? get_permalink() : home_url('/');
    $finalizado = isset($_GET['mnatal_fim']);

    ob_start();
    ?>
    <div class="mnatal-gp">
        <?php if ($finalizado) : ?>
            <div class="mnatal-gp-aviso mnatal-gp-sucesso">
                Cadastro finalizado. Obrigado por colaborar com a Arquidiocese!
            </div>
            <p class="mnatal-gp-credito">Feito por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
        </div>
            <?php return ob_get_clean(); ?>
        <?php endif; ?>

        <?php if ($resultado && !empty($resultado['sucesso'])) : ?>
            <div class="mnatal-gp-aviso mnatal-gp-sucesso"><?php echo esc_html($resultado['sucesso']); ?></div>
            <div class="mnatal-gp-novo">
                <p><strong>Deseja fazer um novo cadastro?</strong></p>
                <p class="mnatal-gp-novo-botoes">
                    <a class="mnatal-gp-btn" href="<?php echo esc_url(add_query_arg('mnatal_novo', time(), $url_atual)); ?>">Sim</a>
                    <a class="mnatal-gp-btn mnatal-gp-btn-secundario" href="<?php echo esc_url(add_query_arg('mnatal_fim', '1', $url_atual)); ?>">Não</a>
                </p>
            </div>
            <p class="mnatal-gp-credito">Feito por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
        </div>
            <?php return ob_get_clean(); ?>
        <?php elseif ($resultado && !empty($resultado['erro'])) : ?>
            <div class="mnatal-gp-aviso mnatal-gp-erro"><?php echo esc_html($resultado['erro']); ?></div>
        <?php endif; ?>

        <form class="mnatal-gp-form" method="post">
            <?php wp_nonce_field('mnatal_gp_form', 'mnatal_gp_nonce'); ?>
            <input type="text" name="mnatal_site" value="" tabindex="-1" autocomplete="off" class="mnatal-gp-oculto" aria-hidden="true">

            <p>
                <label for="mnatal-paroquia"><strong>Nome</strong></label>
                <input type="text" id="mnatal-paroquia" name="mnatal_paroquia" required
                       value="<?php echo esc_attr($valor('paroquia')); ?>"
                       placeholder="Ex.: Paróquia São José">
            </p>

            <?php $foranias = mnatal_gp_foranias(); ?>
            <?php if (!empty($foranias)) : ?>
            <p>
                <label for="mnatal-forania"><strong>Forania</strong></label>
                <select id="mnatal-forania" name="mnatal_forania" required>
                    <option value="">Selecione a Forania</option>
                    <?php foreach ($foranias as $opcao_forania) : ?>
                        <option value="<?php echo esc_attr($opcao_forania); ?>" <?php selected($valor('forania'), $opcao_forania); ?>><?php echo esc_html($opcao_forania); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <?php endif; ?>

            <p>
                <label for="mnatal-tipo"><strong>Tipo de cadastro</strong></label>
                <select id="mnatal-tipo" name="mnatal_tipo" required>
                    <option value="">Selecione</option>
                    <?php foreach (mnatal_gp_tipos() as $opcao_tipo) : ?>
                        <option value="<?php echo esc_attr($opcao_tipo); ?>" <?php selected($valor('tipo'), $opcao_tipo); ?>><?php echo esc_html($opcao_tipo); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <div class="mnatal-gp-linha">
                <p>
                    <label for="mnatal-uf"><strong>Estado</strong></label>
                    <select id="mnatal-uf" name="mnatal_uf" required data-mnatal-uf>
                        <?php foreach (mnatal_gp_ufs() as $sigla => $nome) : ?>
                            <option value="<?php echo esc_attr($sigla); ?>" <?php selected($valor('uf') !== '' ? $valor('uf') : $uf_padrao, $sigla); ?>>
                                <?php echo esc_html($sigla . ' — ' . $nome); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="mnatal-cidade"><strong>Cidade</strong></label>
                    <select id="mnatal-cidade" name="mnatal_cidade" required data-mnatal-cidade
                            data-valor="<?php echo esc_attr($valor('cidade')); ?>">
                        <option value="">Carregando cidades do IBGE...</option>
                    </select>
                </p>
            </div>

            <?php foreach (mnatal_gp_datas() as $chave => $data) : ?>
            <p>
                <label for="mnatal-<?php echo esc_attr($chave); ?>"><strong>Horário da <?php echo esc_html($data['rotulo']); ?></strong></label>
                <input type="text" id="mnatal-<?php echo esc_attr($chave); ?>" name="mnatal_<?php echo esc_attr($chave); ?>"
                       value="<?php echo esc_attr($valor($chave)); ?>"
                       placeholder="Ex.: 19h30 — se houver mais de uma, separe por vírgula: 18h, 20h">
            </p>
            <?php endforeach; ?>

            <p>
                <label for="mnatal-obs"><strong>Observações</strong> <span class="mnatal-gp-opcional">(opcional)</span></label>
                <textarea id="mnatal-obs" name="mnatal_obs" rows="3"
                          placeholder="Ex.: Missa campal na praça da matriz"><?php echo esc_textarea($valor('obs')); ?></textarea>
            </p>

            <p>
                <label for="mnatal-telefone-contato"><strong>Telefone de contato</strong> <span class="mnatal-gp-opcional">(para os fiéis tirarem dúvidas — aparece na página)</span></label>
                <input type="tel" id="mnatal-telefone-contato" name="mnatal_telefone_contato"
                       value="<?php echo esc_attr($valor('telefone_contato')); ?>"
                       placeholder="Ex.: (17) 99999-9999">
            </p>

            <fieldset class="mnatal-gp-responsavel">
                <legend><strong>Quem está cadastrando</strong> <span class="mnatal-gp-opcional">(para controle da Arquidiocese — não aparece na página)</span></legend>
                <p>
                    <label for="mnatal-resp-nome"><strong>Seu nome</strong></label>
                    <input type="text" id="mnatal-resp-nome" name="mnatal_resp_nome" required
                           value="<?php echo esc_attr($valor('resp_nome')); ?>">
                </p>
                <div class="mnatal-gp-linha">
                    <p>
                        <label for="mnatal-resp-email"><strong>Seu e-mail</strong></label>
                        <input type="email" id="mnatal-resp-email" name="mnatal_resp_email" required
                               value="<?php echo esc_attr($valor('resp_email')); ?>">
                    </p>
                    <p>
                        <label for="mnatal-resp-telefone"><strong>Seu telefone</strong></label>
                        <input type="tel" id="mnatal-resp-telefone" name="mnatal_resp_telefone" required
                               value="<?php echo esc_attr($valor('resp_telefone')); ?>"
                               placeholder="Ex.: (17) 99999-9999">
                    </p>
                </div>
            </fieldset>

            <?php $captcha = mnatal_gp_captcha_gerar(); ?>
            <p>
                <label for="mnatal-captcha"><strong>Verificação:</strong> quanto é <?php echo (int) $captcha['a']; ?> + <?php echo (int) $captcha['b']; ?>?</label>
                <input type="number" id="mnatal-captcha" name="mnatal_captcha" required inputmode="numeric"
                       placeholder="Digite o resultado da conta">
                <input type="hidden" name="mnatal_captcha_tempo" value="<?php echo (int) $captcha['tempo']; ?>">
                <input type="hidden" name="mnatal_captcha_token" value="<?php echo esc_attr($captcha['token']); ?>">
            </p>

            <p>
                <button type="submit" name="mnatal_gp_enviar" value="1" class="mnatal-gp-btn">
                    Cadastrar horários <?php echo (int) $ano; ?>/<?php echo (int) ($ano + 1); ?>
                </button>
            </p>
            <p class="mnatal-gp-credito">Feito por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
        </form>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('missas_natal_formulario', 'mnatal_gp_render_formulario');
add_shortcode('missas_de_natal_formulario', 'mnatal_gp_render_formulario');

/* ------------------------------------------------------------------ */
/*  Exibição — [missas_natal]                                          */
/*  Ordem alfabética de paróquia e cidade.                             */
/* ------------------------------------------------------------------ */

function mnatal_gp_render_lista($atts = array()) {
    mnatal_gp_enqueue_assets();
    $ano = mnatal_gp_ano_atual();

    $cadastros = get_posts(array(
        'post_type'      => 'missa_natal',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'meta_query'     => array(
            array('key' => '_mnatal_ano', 'value' => $ano),
        ),
    ));

    $itens = array();
    foreach ($cadastros as $post) {
        $itens[] = array(
            'paroquia' => $post->post_title,
            'forania'  => get_post_meta($post->ID, '_mnatal_forania', true),
            'tipo'     => get_post_meta($post->ID, '_mnatal_tipo', true),
            'telefone_contato' => get_post_meta($post->ID, '_mnatal_telefone_contato', true),
            'cidade'   => get_post_meta($post->ID, '_mnatal_cidade', true),
            'uf'       => get_post_meta($post->ID, '_mnatal_uf', true),
            'obs'      => get_post_meta($post->ID, '_mnatal_obs', true),
            'horarios' => array(
                'missa_24' => get_post_meta($post->ID, '_mnatal_missa_24', true),
                'missa_25' => get_post_meta($post->ID, '_mnatal_missa_25', true),
                'missa_31' => get_post_meta($post->ID, '_mnatal_missa_31', true),
                'missa_01' => get_post_meta($post->ID, '_mnatal_missa_01', true),
            ),
        );
    }

    // Ordenação inicial: Forania, Cidade, Santuário, Paróquia, Capela e
    // Comunidade; dentro de cada grupo, ordem alfabética pelo nome.
    $ordem_tipo = array_flip(mnatal_gp_tipos());
    usort($itens, function ($a, $b) use ($ordem_tipo) {
        $por_forania = strcasecmp(remove_accents($a['forania']), remove_accents($b['forania']));
        if ($por_forania !== 0) {
            return $por_forania;
        }
        $por_cidade = strcasecmp(remove_accents($a['cidade']), remove_accents($b['cidade']));
        if ($por_cidade !== 0) {
            return $por_cidade;
        }
        $tipo_a = isset($ordem_tipo[$a['tipo']]) ? $ordem_tipo[$a['tipo']] : 99;
        $tipo_b = isset($ordem_tipo[$b['tipo']]) ? $ordem_tipo[$b['tipo']] : 99;
        if ($tipo_a !== $tipo_b) {
            return $tipo_a - $tipo_b;
        }
        return strcasecmp(remove_accents($a['paroquia']), remove_accents($b['paroquia']));
    });

    $cidades = array();
    foreach ($itens as $item) {
        $rotulo = $item['cidade'] . '/' . $item['uf'];
        $cidades[$rotulo] = true;
    }
    $cidades = array_keys($cidades);
    sort($cidades);

    ob_start();
    ?>
    <div class="mnatal-gp">
        <p class="mnatal-gp-subtitulo">Horários das Missas de Natal e Ano Novo — <?php echo (int) $ano; ?>/<?php echo (int) ($ano + 1); ?></p>

        <?php if (empty($itens)) : ?>
            <div class="mnatal-gp-aviso">Nenhuma paróquia cadastrou os horários ainda.</div>
        <?php else : ?>
            <div class="mnatal-gp-filtros">
                <input type="search" class="mnatal-gp-busca" data-mnatal-busca
                       placeholder="Buscar por paróquia ou cidade" aria-label="Buscar por paróquia ou cidade">
                <select class="mnatal-gp-filtro-cidade" data-mnatal-filtro-forania aria-label="Filtrar por Forania">
                    <option value="">Todas as Foranias</option>
                    <?php foreach (mnatal_gp_foranias() as $opcao_forania) : ?>
                        <option value="<?php echo esc_attr($opcao_forania); ?>"><?php echo esc_html($opcao_forania); ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="mnatal-gp-filtro-cidade" data-mnatal-filtro-tipo aria-label="Filtrar por tipo">
                    <option value="">Santuários, paróquias, capelas e comunidades</option>
                    <?php foreach (mnatal_gp_tipos() as $opcao_tipo) : ?>
                        <option value="<?php echo esc_attr($opcao_tipo); ?>"><?php echo esc_html($opcao_tipo); ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="mnatal-gp-filtro-cidade" data-mnatal-filtro-cidade aria-label="Filtrar por cidade">
                    <option value="">Todas as cidades</option>
                    <?php foreach ($cidades as $cidade) : ?>
                        <option value="<?php echo esc_attr($cidade); ?>"><?php echo esc_html($cidade); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mnatal-gp-lista">
                <?php foreach ($itens as $item) : ?>
                <article class="mnatal-gp-card"
                         data-mnatal-texto="<?php echo esc_attr(remove_accents(strtolower($item['paroquia'] . ' ' . $item['forania'] . ' ' . $item['tipo'] . ' ' . $item['cidade'] . '/' . $item['uf']))); ?>"
                         data-mnatal-cidade="<?php echo esc_attr($item['cidade'] . '/' . $item['uf']); ?>"
                         data-mnatal-tipo="<?php echo esc_attr($item['tipo']); ?>"
                         data-mnatal-forania="<?php echo esc_attr($item['forania']); ?>">
                    <?php if ($item['tipo'] !== '') : ?>
                        <span class="mnatal-gp-tipo"><?php echo esc_html($item['tipo']); ?></span>
                    <?php endif; ?>
                    <h3 class="mnatal-gp-paroquia"><?php echo esc_html($item['paroquia']); ?></h3>
                    <p class="mnatal-gp-cidade"><?php echo esc_html($item['cidade'] . '/' . $item['uf']); ?><?php if ($item['forania'] !== '') : ?> · <?php echo esc_html($item['forania']); ?><?php endif; ?></p>
                    <ul class="mnatal-gp-horarios">
                        <?php foreach (mnatal_gp_datas() as $chave => $data) : ?>
                            <?php if ($item['horarios'][$chave] !== '') : ?>
                            <li>
                                <span class="mnatal-gp-data"><?php echo esc_html($data['curto']); ?></span>
                                <span class="mnatal-gp-hora"><?php echo esc_html($item['horarios'][$chave]); ?></span>
                            </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($item['telefone_contato'] !== '') : ?>
                        <p class="mnatal-gp-contato">Telefone de contato para dúvidas:
                            <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $item['telefone_contato'])); ?>"><?php echo esc_html($item['telefone_contato']); ?></a>
                        </p>
                    <?php endif; ?>
                    <?php if ($item['obs'] !== '') : ?>
                        <p class="mnatal-gp-obs"><?php echo esc_html($item['obs']); ?></p>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
            <p class="mnatal-gp-vazio" data-mnatal-vazio hidden>Nenhuma paróquia encontrada para essa busca.</p>
        <?php endif; ?>

        <p class="mnatal-gp-credito">Feito por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('missas_natal', 'mnatal_gp_render_lista');
add_shortcode('missas_de_natal', 'mnatal_gp_render_lista');

/* ------------------------------------------------------------------ */
/*  Configurações                                                      */
/* ------------------------------------------------------------------ */

add_action('admin_menu', function () {
    // Dentro do menu do plugin: Missas de Natal > Configurações
    add_submenu_page(
        'edit.php?post_type=missa_natal',
        'Missas de Natal e Ano Novo — Configurações',
        'Configurações',
        'manage_options',
        'missas-natal-gp',
        'mnatal_gp_settings_page'
    );
    // E também em Configurações > Missas de Natal
    add_options_page(
        'Missas de Natal e Ano Novo',
        'Missas de Natal',
        'manage_options',
        'missas-natal-gp-config',
        'mnatal_gp_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('mnatal_gp_options', 'mnatal_gp_options', array(
        'sanitize_callback' => function ($input) {
            $uf = isset($input['uf_padrao']) ? strtoupper(sanitize_text_field($input['uf_padrao'])) : 'SP';
            return array(
                'moderacao' => !empty($input['moderacao']) ? 1 : 0,
                'uf_padrao' => array_key_exists($uf, mnatal_gp_ufs()) ? $uf : 'SP',
                'whatsapp_ativo'  => !empty($input['whatsapp_ativo']) ? 1 : 0,
                'whatsapp_numero' => isset($input['whatsapp_numero']) ? mnatal_gp_normalizar_telefone_br(sanitize_text_field($input['whatsapp_numero'])) : '',
                'whatsapp_token' => isset($input['whatsapp_token']) ? sanitize_text_field($input['whatsapp_token']) : '',
                'foranias' => isset($input['foranias']) ? sanitize_textarea_field($input['foranias']) : '',
                'url_exibicao' => isset($input['url_exibicao']) ? esc_url_raw($input['url_exibicao']) : '',
                'emails_aviso' => isset($input['emails_aviso']) ? sanitize_textarea_field($input['emails_aviso']) : '',
                'whatsapp_endpoint' => isset($input['whatsapp_endpoint']) && $input['whatsapp_endpoint'] !== ''
                    ? esc_url_raw($input['whatsapp_endpoint'])
                    : 'https://atendimento.grupoperussi.cloud/backend/api/messages/send',
                'whatsapp_webhook' => isset($input['whatsapp_webhook']) ? esc_url_raw($input['whatsapp_webhook']) : '',
            );
        },
    ));
});

function mnatal_gp_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $options = mnatal_gp_get_options();
    $ano = mnatal_gp_ano_atual();
    ?>
    <div class="wrap">
        <h1>Missas de Natal e Ano Novo</h1>
        <p>Plugin desenvolvido por <strong><a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a></strong> — grupoperussi.cloud</p>

        <h2>Como usar</h2>
        <p>Crie a página do formulário para as paróquias e cole:</p>
        <p><code>[missas_natal_formulario]</code></p>
        <p>Crie a página de exibição dos horários e cole:</p>
        <p><code>[missas_natal]</code></p>
        <p>As datas são automáticas: 24/12/<?php echo (int) $ano; ?>, 25/12/<?php echo (int) $ano; ?>, 31/12/<?php echo (int) $ano; ?> e 01/01/<?php echo (int) ($ano + 1); ?>. A lista sai em ordem alfabética de paróquia e cidade, com busca e filtro por cidade. Cidade e estado vêm do IBGE.</p>
        <p>Os cadastros ficam em <strong>Missas de Natal</strong>, no menu do painel, onde dá para editar, aprovar ou excluir. As configurações ficam em <strong>Missas de Natal &gt; Configurações</strong>.</p>

        <form method="post" action="options.php">
            <?php settings_fields('mnatal_gp_options'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">Aprovação dos cadastros</th>
                    <td>
                        <label>
                            <input type="checkbox" name="mnatal_gp_options[moderacao]" value="1" <?php checked($options['moderacao'], 1); ?>>
                            Aguardar aprovação antes de aparecer na página
                        </label>
                        <p class="description">Desmarcado, o cadastro aparece na página assim que a paróquia envia.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_uf">Estado padrão do formulário</label></th>
                    <td>
                        <select id="mnatal_gp_uf" name="mnatal_gp_options[uf_padrao]">
                            <?php foreach (mnatal_gp_ufs() as $sigla => $nome) : ?>
                                <option value="<?php echo esc_attr($sigla); ?>" <?php selected($options['uf_padrao'], $sigla); ?>>
                                    <?php echo esc_html($sigla . ' — ' . $nome); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_foranias">Foranias</label></th>
                    <td>
                        <textarea id="mnatal_gp_foranias" class="large-text" rows="6"
                                  name="mnatal_gp_options[foranias]"
                                  placeholder="Uma Forania por linha, ex.:&#10;Forania São José&#10;Forania Nossa Senhora Aparecida"><?php echo esc_textarea($options['foranias']); ?></textarea>
                        <p class="description">Cadastre uma Forania por linha. Elas viram as opções de seleção no formulário, logo abaixo do nome, e o filtro de Forania na exibição.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_url_exibicao">Página de exibição</label></th>
                    <td>
                        <input type="url" id="mnatal_gp_url_exibicao" class="large-text"
                               name="mnatal_gp_options[url_exibicao]"
                               value="<?php echo esc_attr($options['url_exibicao']); ?>"
                               placeholder="https://arquidiocesesjrp.org.br/missas-de-natal/">
                        <p class="description">Link que vai na mensagem do WhatsApp. Se deixar vazio, o plugin procura sozinho a página com o shortcode <code>[missas_natal]</code>.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_emails">E-mails que recebem o aviso</label></th>
                    <td>
                        <textarea id="mnatal_gp_emails" class="large-text" rows="3"
                                  name="mnatal_gp_options[emails_aviso]"
                                  placeholder="nome@arquidiocese.org.br, outro@arquidiocese.org.br"><?php echo esc_textarea($options['emails_aviso']); ?></textarea>
                        <p class="description">Igual ao aviso do WhatsApp, mas por e-mail, com a prévia completa do cadastro. Pode colocar mais de uma pessoa: separe os e-mails por vírgula ou um por linha. Deixe vazio para não enviar.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Aviso por WhatsApp</th>
                    <td>
                        <label>
                            <input type="checkbox" name="mnatal_gp_options[whatsapp_ativo]" value="1" <?php checked($options['whatsapp_ativo'], 1); ?>>
                            Avisar no WhatsApp quando preencherem o formulário
                        </label>
                        <p class="description">Usa a API do CRM Grupo Perussi (atendimento.grupoperussi.cloud): a mensagem chega no WhatsApp do número cadastrado abaixo.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_whats_numero">Número que recebe o aviso</label></th>
                    <td>
                        <input type="tel" id="mnatal_gp_whats_numero" class="regular-text"
                               name="mnatal_gp_options[whatsapp_numero]"
                               value="<?php echo esc_attr($options['whatsapp_numero']); ?>"
                               placeholder="Ex.: (17) 99999-9999">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_whats_token">Token da API do CRM</label></th>
                    <td>
                        <input type="password" id="mnatal_gp_whats_token" class="regular-text" autocomplete="off"
                               name="mnatal_gp_options[whatsapp_token]"
                               value="<?php echo esc_attr($options['whatsapp_token']); ?>"
                               placeholder="Token Bearer do CRM">
                        <p class="description">Token de autorização da API de envio de mensagens do CRM. Guarde como uma senha.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_whats_endpoint">Endpoint da API</label></th>
                    <td>
                        <input type="url" id="mnatal_gp_whats_endpoint" class="large-text"
                               name="mnatal_gp_options[whatsapp_endpoint]"
                               value="<?php echo esc_attr($options['whatsapp_endpoint']); ?>">
                        <p class="description">Padrão: https://atendimento.grupoperussi.cloud/backend/api/messages/send</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mnatal_gp_whats_webhook">Webhook (opcional)</label></th>
                    <td>
                        <input type="url" id="mnatal_gp_whats_webhook" class="regular-text"
                               name="mnatal_gp_options[whatsapp_webhook]"
                               value="<?php echo esc_attr($options['whatsapp_webhook']); ?>"
                               placeholder="https://...">
                        <p class="description">Se você usa outro serviço de WhatsApp (Z-API, Evolution etc.), informe a URL e o plugin envia um POST com a mensagem em JSON a cada cadastro.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Salvar configurações'); ?>
        </form>

        <?php if (isset($_GET['mnatal_whatsapp_teste'])) : ?>
            <?php if ($_GET['mnatal_whatsapp_teste'] === 'ok') : ?>
                <div class="notice notice-success"><p>Mensagem de teste enviada. Confira o WhatsApp do número cadastrado.</p></div>
            <?php else : ?>
                <div class="notice notice-error"><p>Não foi possível enviar o teste. Confira se o aviso está ativado e se número e token do CRM estão preenchidos e salvos.</p></div>
            <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="mnatal_gp_whatsapp_teste">
            <?php wp_nonce_field('mnatal_gp_whatsapp_teste'); ?>
            <?php submit_button('Enviar mensagem de teste no WhatsApp', 'secondary'); ?>
        </form>

        <?php if (isset($_GET['mnatal_email_teste'])) : ?>
            <?php if ($_GET['mnatal_email_teste'] === 'ok') : ?>
                <div class="notice notice-success"><p>E-mail de teste enviado para os endereços cadastrados.</p></div>
            <?php else : ?>
                <div class="notice notice-error"><p>Não foi possível enviar o e-mail de teste. Confira se os e-mails estão preenchidos e salvos.</p></div>
            <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="mnatal_gp_email_teste">
            <?php wp_nonce_field('mnatal_gp_email_teste'); ?>
            <?php submit_button('Enviar e-mail de teste', 'secondary'); ?>
        </form>
    </div>
    <?php
}
