<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php /* Dashboard do estudante (layout "Painel do aluno"). Preenchido por js/dashboard/student-home-v2.js.
        Variáveis: $sdFirst (primeiro nome de quem entrou), $sdName (nome completo), $sdErrorsUrl, $sdTrailUrl, $sdTutorUrl */ ?>

        <!-- Saudação: «Olá, <nome do usuário que entrou>» -->
        <header class="sd2-hello">
            <div>
                <h1>Olá, <span id="sd-first"><?php echo htmlspecialchars($sdFirst); ?></span></h1>
                <p>Acompanhe o seu progresso em frações e veja o que estudar a seguir.</p>
            </div>
            <div class="sd2-hello-actions">
                <button type="button" class="sd2-btn-ghost" id="sd-listen" style="display:none" aria-pressed="false" aria-label="Ouvir o resumo da minha aprendizagem">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg>
                    <span>Ouvir resumo</span></button>
                <a class="sd2-btn" href="<?php echo $sdTrailUrl; ?>">▶ Continuar a trilha</a>
            </div>
        </header>

        <div class="sd2">

            <!-- Meu painel + cartões de indicadores (cada um com a sua cor) -->
            <div class="sd2-top">
                <section class="sd2-hero" aria-labelledby="sd-level-title">
                    <span class="sd2-eyebrow-w" id="sd-eyebrow">Meu painel</span>
                    <div class="sd2-hero-mid">
                        <div>
                            <h2 class="sd2-hero-name" id="sd-name"><?php echo htmlspecialchars($sdName); ?></h2>
                            <div class="sd2-level" title="">
                                <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="#ffd166" d="M12 2l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 16.9 6.1 20.1l1.3-6.6L2.5 8.9l6.6-.8z"/></svg>
                                <span id="sd-level-title">Nível</span> <b id="sd-level">—</b>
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
                    <div class="sd2-hero-stats">
                        <div><b id="sd-hero-a">—</b><span>conceitos do jogo praticados</span></div>
                        <div><b id="sd-hero-b">—</b><span id="sd-hero-b-l">conceito dominado</span></div>
                    </div>
                    <span id="sd-hero-foot" hidden></span>
                </section>

                <section class="sd2-kpis" aria-label="Indicadores">
                    <div class="sd-kpi sd-kpi-blue sd2-k-wide">
                        <div class="sd-kpi-top"><span>Progresso geral da trilha</span><i class="glyphicon glyphicon-road"></i></div>
                        <div class="sd2-k-row"><div class="sd-kpi-v" id="sd-k-prog">—</div><div class="sd-kpi-s" id="sd-k-prog-s">etapas concluídas</div></div>
                        <div class="sd2-k-bar" aria-hidden="true"><i id="sd-k-prog-bar" style="width:0%"></i></div>
                    </div>
                    <div class="sd-kpi sd-kpi-green">
                        <div class="sd-kpi-top"><span>Dominados</span><i class="glyphicon glyphicon-ok-circle"></i></div>
                        <div class="sd-kpi-v" id="sd-k-dom">—</div>
                        <div class="sd-kpi-s">domínio medido ≥ 95%</div>
                    </div>
                    <div class="sd-kpi sd-kpi-orange">
                        <div class="sd-kpi-top"><span>Em desenvolvimento</span><i class="glyphicon glyphicon-time"></i></div>
                        <div class="sd-kpi-v" id="sd-k-dev">—</div>
                        <div class="sd-kpi-s" id="sd-k-dev-s">conceitos sendo aprendidos</div>
                    </div>
                    <div class="sd-kpi sd-kpi-gray">
                        <div class="sd-kpi-top"><span>Não iniciados</span><i class="glyphicon glyphicon-record"></i></div>
                        <div class="sd-kpi-v" id="sd-k-new">—</div>
                        <div class="sd-kpi-s">conceitos sem prática</div>
                    </div>
                    <div class="sd-kpi sd-kpi-purple">
                        <div class="sd-kpi-top"><span>Exercícios</span><i class="glyphicon glyphicon-pencil"></i></div>
                        <div class="sd-kpi-v" id="sd-k-ex">—</div>
                        <div class="sd-kpi-s" id="sd-k-ex-s">acerto(s)</div>
                    </div>
                    <div class="sd-kpi sd-kpi-teal">
                        <div class="sd-kpi-top"><span>Taxa de acertos</span><i class="glyphicon glyphicon-screenshot"></i></div>
                        <div class="sd-kpi-v" id="sd-k-rate">—</div>
                        <div class="sd-kpi-s" id="sd-k-weak">taxa de acerto nos exercícios</div>
                    </div>
                    <div class="sd-kpi sd-kpi-fire">
                        <div class="sd-kpi-top"><span>Sequência</span><i class="glyphicon glyphicon-fire"></i></div>
                        <div class="sd-kpi-v" id="sd-k-streak">—</div>
                        <div class="sd-kpi-s" id="sd-k-streak-s">dias seguidos de estudo</div>
                    </div>
                </section>
            </div>

            <!-- Evolução + Resumo das questões -->
            <div class="sd2-row sd2-row-evo">
                <section class="sd2-card" aria-labelledby="sd-evo-title">
                    <header class="sd2-head">
                        <div><h2 id="sd-evo-title">Evolução da aprendizagem</h2><p>Domínio médio, taxa de acerto e taxa de erros por período</p></div>
                        <div class="sd-periods" role="tablist" aria-label="Período da evolução">
                            <button type="button" role="tab" data-period="diario" class="active" aria-selected="true">Diário</button>
                            <button type="button" role="tab" data-period="semanal" aria-selected="false">Semanal</button>
                            <button type="button" role="tab" data-period="mensal" aria-selected="false">Mensal</button>
                            <button type="button" role="tab" data-period="trimestral" aria-selected="false">Trimestral</button>
                            <button type="button" role="tab" data-period="anual" aria-selected="false">Anual</button>
                        </div>
                    </header>
                    <div class="sd2-legend">
                        <span><i style="background:#2563eb"></i>Domínio médio</span>
                        <span><i style="background:#15803d"></i>Taxa de acerto <small id="sd-evo-unit">do dia</small></span>
                        <span><i style="background:#d97706"></i>Taxa de erros</span>
                    </div>
                    <div id="sd-evo-chart" class="sd-chart"><p class="sd-muted">Carregando…</p></div>
                    <div class="sd2-evo-summary" id="sd-evo-summary"></div>
                </section>

                <section class="sd2-card" aria-labelledby="sd-ex-title">
                    <header class="sd2-head"><div><h2 id="sd-ex-title">Resumo das questões</h2><p>Todas as respostas registradas</p></div></header>
                    <div id="sd-qsum"><p class="sd-muted">Carregando…</p></div>
                    <div class="sd2-rate"><span>Taxa de acerto</span><b id="sd-rate">—</b></div>
                </section>
            </div>

            <!-- Desempenho por conceito · Próxima atividade · O que já domino / Precisa de atenção -->
            <div class="sd2-row sd2-row-3">
                <section class="sd2-card" aria-labelledby="sd-perf-title">
                    <header class="sd2-head">
                        <div><h2 id="sd-perf-title">Desempenho por conceito</h2><p>Tentativas e acertos</p></div>
                        <a class="sd2-link" href="<?php echo $sdErrorsUrl; ?>">Análise de erros →</a>
                    </header>
                    <div id="sd-perf"><p class="sd-muted">Carregando…</p></div>
                </section>

                <section class="sd2-card sd2-next" aria-labelledby="sd-next-title">
                    <h2 class="sd2-sr" id="sd-next-title">Próxima atividade recomendada</h2>
                    <div id="sd-next"><p class="sd-muted">Carregando…</p></div>
                </section>

                <div class="sd2-col">
                    <section class="sd2-card" id="sd-dom-card" aria-labelledby="sd-dom-title">
                        <header class="sd2-head sd2-head-sm"><h2 id="sd-dom-title"><span class="sd2-ico ok" aria-hidden="true">✓</span> <span id="sd-dom-h">O que já domino</span></h2><span class="sd2-count" id="sd-dom-n">0</span></header>
                        <div id="sd-dom"><p class="sd-muted">Carregando…</p></div>
                    </section>
                    <section class="sd2-card sd2-att" id="sd-att-card" aria-labelledby="sd-att-title">
                        <header class="sd2-head sd2-head-sm"><h2 id="sd-att-title"><span class="sd2-ico warn" aria-hidden="true">!</span> Precisa de atenção</h2><span class="sd2-count warn" id="sd-att-n">0</span></header>
                        <div id="sd-att" data-errors-url="<?php echo $sdErrorsUrl; ?>"><p class="sd-muted">Carregando…</p></div>
                    </section>
                </div>
            </div>

            <!-- Sua trilha de aprendizagem -->
            <section class="sd2-card" id="sd-trail-card" aria-labelledby="sd-trail-title">
                <header class="sd2-head">
                    <div><h2 id="sd-trail-title">Sua trilha de aprendizagem</h2><p id="sd-trail-sub">Selecione uma etapa para ver detalhes</p></div>
                    <div class="sd2-trail-tools">
                        <ul class="sd2-trail-legend" aria-label="Legenda dos estados">
                            <li><i class="st-dominado"></i>Dominado</li><li><i class="st-aprendizagem"></i>Em aprendizagem</li>
                            <li><i class="st-recomendado"></i>Recomendado</li><li><i class="st-nao_iniciado"></i>Não iniciado</li>
                        </ul>
                        <a class="sd2-link" href="<?php echo $sdTrailUrl; ?>">Abrir trilha →</a>
                    </div>
                </header>
                <div id="sd-trail"><p class="sd-muted">Carregando…</p></div>
            </section>

            <!-- Comparação entre conceitos · Domínio dos conceitos -->
            <section class="sd2-card" aria-labelledby="sd-cmp-title">
                <header class="sd2-head">
                    <div><h2 id="sd-cmp-title">Comparação entre conceitos</h2><p id="sd-cmp-note">Domínio de cada conceito praticado face à média</p></div>
                    <div class="sd2-chips" id="sd-cmp-chips"></div>
                </header>
                <div id="sd-cmp"><p class="sd-muted">Carregando…</p></div>
            </section>

            <!-- Conquistas -->
            <section class="sd2-card" id="conquistas" aria-labelledby="sd-medals-title">
                <header class="sd2-head">
                    <div><h2 id="sd-medals-title">Conquistas</h2><p id="sd-medals-n">—</p></div>
                    <span class="sd2-medals-bar" aria-hidden="true"><i id="sd-medals-bar" style="width:0%"></i></span>
                </header>
                <div class="sd2-banner" id="sd-medals-msg-box" hidden>
                    <span id="sd-medals-msg"></span>
                    <a class="sd2-link" href="<?php echo $sdTutorUrl; ?>">Falar com o Tutor IA →</a>
                </div>
                <div id="sd-medals"><p class="sd-muted">Carregando…</p></div>
            </section>

        </div>
