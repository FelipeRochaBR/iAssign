<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php /* Corpo do dashboard (6 blocos + indicadores). Usado pelo estudante (student/dashboard) e pelo
        professor (professor/dashboard, com filtro de turma e aluno). Preenchido por js/dashboard/student-home.js.
        Variáveis: $sdEyebrow, $sdName, $sdErrorsUrl, $sdTrailUrl */ ?>
        <div class="sd-grid">

            <!-- 1 + 2. Nível atual e domínio médio -->
            <section class="sd-card sd-hero" aria-labelledby="sd-level-title">
                <div class="sd-hero-top">
                    <span class="sd-eyebrow" id="sd-eyebrow"><?php echo htmlspecialchars($sdEyebrow); ?></span>
                    <h1 class="sd-name" id="sd-name"><?php echo htmlspecialchars($sdName); ?></h1>
                    <button type="button" class="sd-listen" id="sd-listen" style="display:none" aria-pressed="false" aria-label="Ouvir o resumo da minha aprendizagem">🔊 <span>Ouvir resumo</span></button>
                </div>
                <div class="sd-hero-mid">
                <div class="sd-level">
                    <div class="sd-level-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M12 2l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 16.9 6.1 20.1l1.3-6.6L2.5 8.9l6.6-.8z"/></svg>
                    </div>
                    <div>
                        <div class="sd-label" id="sd-level-title">Nível atual</div>
                        <div class="sd-level-value" id="sd-level">—</div>
                    </div>
                </div>
                <div class="sd-ring-wrap">
                    <svg class="sd-ring" viewBox="0 0 120 120" role="img" aria-label="Percentual de domínio dos conceitos">
                        <circle cx="60" cy="60" r="50" class="sd-ring-bg"/>
                        <circle cx="60" cy="60" r="50" class="sd-ring-fg" id="sd-ring-fg" stroke-dasharray="0 314.16"/>
                    </svg>
                    <div class="sd-ring-center">
                        <div class="sd-ring-value" id="sd-mastery">—</div>
                        <div class="sd-ring-label">domínio médio</div>
                    </div>
                </div>
                </div>
                <div class="sd-hero-foot" id="sd-hero-foot">Carregando…</div>
            </section>

            <!-- Indicadores (cartões coloridos) -->
            <section class="sd-card sd-kpis" aria-label="Indicadores">
                <div class="sd-kpi sd-kpi-blue">
                    <div class="sd-kpi-top"><span>Progresso geral</span><i class="glyphicon glyphicon-road"></i></div>
                    <div class="sd-kpi-v" id="sd-k-prog">—</div>
                    <div class="sd-kpi-s" id="sd-k-prog-s">etapas da trilha</div>
                </div>
                <div class="sd-kpi sd-kpi-green">
                    <div class="sd-kpi-top"><span>Conceitos dominados</span><i class="glyphicon glyphicon-ok-circle"></i></div>
                    <div class="sd-kpi-v" id="sd-k-dom">—</div>
                    <div class="sd-kpi-s">domínio medido ≥ 95%</div>
                </div>
                <div class="sd-kpi sd-kpi-orange">
                    <div class="sd-kpi-top"><span>Em desenvolvimento</span><i class="glyphicon glyphicon-time"></i></div>
                    <div class="sd-kpi-v" id="sd-k-dev">—</div>
                    <div class="sd-kpi-s" id="sd-k-dev-s">conceitos sendo aprendidos</div>
                </div>
                <div class="sd-kpi sd-kpi-gray">
                    <div class="sd-kpi-top"><span>Ainda não iniciados</span><i class="glyphicon glyphicon-record"></i></div>
                    <div class="sd-kpi-v" id="sd-k-new">—</div>
                    <div class="sd-kpi-s">conceitos sem prática</div>
                </div>
                <div class="sd-kpi sd-kpi-purple">
                    <div class="sd-kpi-top"><span>Exercícios realizados</span><i class="glyphicon glyphicon-pencil"></i></div>
                    <div class="sd-kpi-v" id="sd-k-ex">—</div>
                    <div class="sd-kpi-s" id="sd-k-ex-s">acerto(s)</div>
                </div>
                <div class="sd-kpi sd-kpi-teal">
                    <div class="sd-kpi-top"><span>Taxa de acertos</span><i class="glyphicon glyphicon-stats"></i></div>
                    <div class="sd-kpi-v" id="sd-k-rate">—</div>
                    <div class="sd-kpi-s" id="sd-k-weak">taxa de acerto nos exercícios</div>
                </div>
                <div class="sd-kpi sd-kpi-fire">
                    <div class="sd-kpi-top"><span>Sequência de estudo</span><i class="glyphicon glyphicon-fire"></i></div>
                    <div class="sd-kpi-v" id="sd-k-streak">—</div>
                    <div class="sd-kpi-s" id="sd-k-streak-s">dias seguidos</div>
                </div>
            </section>
            <!-- 5. Evolução da aprendizagem -->
            <section class="sd-card sd-evolution" aria-labelledby="sd-evo-title">
                <header class="sd-card-head">
                    <h2 id="sd-evo-title">Evolução da aprendizagem</h2>
                    <div class="sd-periods" role="tablist" aria-label="Período da evolução">
                        <button type="button" role="tab" data-period="diario" class="active" aria-selected="true">Diário</button>
                        <button type="button" role="tab" data-period="semanal" aria-selected="false">Semanal</button>
                        <button type="button" role="tab" data-period="mensal" aria-selected="false">Mensal</button>
                        <button type="button" role="tab" data-period="trimestral" aria-selected="false">Trimestral</button>
                        <button type="button" role="tab" data-period="anual" aria-selected="false">Anual</button>
                    </div>
                </header>
                <div class="sd-legend sd-legend-row">
                    <span><i class="sd-dot sd-dot-blue"></i>Domínio médio (fim do período)</span>
                    <span><i class="sd-dot sd-dot-green"></i>Taxa de acerto <span id="sd-evo-unit">do dia</span></span>
                    <span><i class="sd-dot sd-dot-red"></i>Taxa de erros</span>
                </div>
                <div id="sd-evo-chart" class="sd-chart"><p class="sd-muted">Carregando…</p></div>
                <div class="sd-evo-summary" id="sd-evo-summary"></div>
            </section>

            <!-- 3 + 4. Resumo das questões: realizadas, corretas, erradas, tempo esgotado -->
            <section class="sd-card" aria-labelledby="sd-ex-title">
                <header class="sd-card-head"><h2 id="sd-ex-title">Resumo das questões</h2></header>
                <div id="sd-qsum"><p class="sd-muted">Carregando…</p></div>
                <div class="sd-rate-line">Taxa de acerto <b id="sd-rate">—</b></div>
            </section>

            <!-- Linha: desempenho por conceito + próxima atividade + o que já domina + precisa de atenção -->
            <div class="sd-row4">
            <!-- Desempenho por conceito: tentativas × acertos -->
            <section class="sd-card sd-perf" aria-labelledby="sd-perf-title">
                <header class="sd-card-head">
                    <h2 id="sd-perf-title">Desempenho por conceito</h2>
                    <a class="sd-link" href="<?php echo $sdErrorsUrl; ?>">análise de erros ›</a>
                </header>
                <div id="sd-perf"><p class="sd-muted">Carregando…</p></div>
            </section>

            <!-- Coluna da direita: próxima atividade, o que já domina e o que precisa de atenção -->
            <div class="sd-stack">
                <!-- 6. Próxima atividade recomendada -->
                <section class="sd-card sd-next" aria-labelledby="sd-next-title">
                    <header class="sd-card-head"><h2 id="sd-next-title">Próxima atividade recomendada</h2></header>
                    <div id="sd-next"><p class="sd-muted">Carregando…</p></div>
                </section>

                <section class="sd-card sd-dom" id="sd-dom-card" aria-labelledby="sd-dom-title">
                    <header class="sd-card-head"><h2 id="sd-dom-title"><span class="sd-ok-ico" aria-hidden="true">✔</span> <span id="sd-dom-h">O que já domino</span></h2><span class="sd-muted" id="sd-dom-n"></span></header>
                    <div id="sd-dom"><p class="sd-muted">Carregando…</p></div>
                </section>

                <section class="sd-card sd-att" id="sd-att-card" aria-labelledby="sd-att-title">
                    <header class="sd-card-head"><h2 id="sd-att-title"><span class="sd-att-ico" aria-hidden="true">!</span> Precisa de atenção</h2><span class="sd-muted" id="sd-att-n"></span></header>
                    <div id="sd-att" data-errors-url="<?php echo $sdErrorsUrl; ?>" data-trail-url="<?php echo $sdTrailUrl; ?>"><p class="sd-muted">Carregando…</p></div>
                </section>
            </div>
            </div><!-- /sd-row4 -->

            <?php /* A trilha (mapa de conceitos e detalhes) fica só na página «Trilha das Conquistas». */ ?>
            <!-- Comparação entre conceitos: ranking do domínio, com a média -->
            <section class="sd-card sd-span3" aria-labelledby="sd-cmp-title">
                <header class="sd-card-head">
                    <h2 id="sd-cmp-title">Comparação entre conceitos <small class="sd-sub">· Domínio dos conceitos</small></h2>
                </header>
                <p class="sd-muted" id="sd-cmp-note"></p>
                <div id="sd-cmp"><p class="sd-muted">Carregando…</p></div>
            </section>


        </div>
