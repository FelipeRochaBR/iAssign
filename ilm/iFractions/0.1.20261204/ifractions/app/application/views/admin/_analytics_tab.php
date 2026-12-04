<?php
/**
 * Aba "Análise Global" (filtros + gráficos de js/admin-analytics.js).
 * Compartilhada pelo painel do administrador e pelo do Diretor Pedagógico.
 * Espera $isDiretor (bool): esconde ações de escrita para o diretor.
 */
$isDiretor = !empty($isDiretor);
?>
            <div id="analytics-tab" class="tab-pane fade">
                <div class="panel panel-default">
                    <div class="panel-body">
                        <div class="row">
                            <div class="col-md-2">
                                <label data-i18n="admin.filter_class">Turma</label>
                                <select id="aaf-class" class="form-control"><option value="" data-i18n="common.loading">Carregando...</option></select>
                            </div>
                            <div class="col-md-1">
                                <label data-i18n="admin.filter_year">Ano</label>
                                <select id="aaf-year" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                            </div>
                            <div class="col-md-1">
                                <label data-i18n="admin.filter_semester">Semestre</label>
                                <select id="aaf-semester" class="form-control">
                                    <option value="" data-i18n="common.all">Todos</option>
                                    <option value="1">1º</option>
                                    <option value="2">2º</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label data-i18n="admin.filter_professor">Professor</label>
                                <select id="aaf-professor" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                            </div>
                            <div class="col-md-2">
                                <label data-i18n="admin.filter_student">Aluno</label>
                                <select id="aaf-student" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                            </div>
                            <div class="col-md-2">
                                <label data-i18n="admin.filter_game">Jogo</label>
                                <select id="aaf-game" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                            </div>
                            <div class="col-md-2">
                                <label data-i18n="admin.filter_operator">Operador</label>
                                <select id="aaf-operator" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                            </div>
                        </div>
                        <div class="row" style="margin-top:10px">
                            <div class="col-md-2">
                                <button id="aaf-apply" class="btn btn-primary btn-block">
                                    <span class="glyphicon glyphicon-filter"></span> <span data-i18n="admin.filter_btn">Filtrar</span>
                                </button>
                            </div>
                            <div class="col-md-3"<?php echo $isDiretor ? ' style="display:none"' : ''; ?>>
                                <button id="aaf-recompute-bayesian" class="btn btn-warning btn-block">
                                    <span class="glyphicon glyphicon-refresh"></span> <span data-i18n="admin.recompute_bayesian_btn">Recalcular Rede Bayesiana</span>
                                </button>
                            </div>
                            <div class="col-md-7">
                                <span id="aaf-recompute-status" style="line-height:34px"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <ul class="nav nav-tabs" id="admin-analytics-tabs">
                    <li class="active"><a href="#aat-class-errors" data-toggle="tab" data-atab="class-errors" data-i18n="admin.tab_class_errors">Erros Globais</a></li>
                    <li><a href="#aat-student-compare" data-toggle="tab" data-atab="student-compare" data-i18n="admin.tab_student_compare">Comparar Alunos</a></li>
                    <li><a href="#aat-repeated-errors" data-toggle="tab" data-atab="repeated-errors" data-i18n="admin.tab_repeated_errors">Erros Repetidos</a></li>
                    <li><a href="#aat-neo4j-graph" data-toggle="tab" data-atab="neo4j-graph" data-i18n="admin.tab_neo4j_graph">Conceitos e Pré-requisitos (Neo4j)</a></li>
                    <li><a href="#aat-bayes" data-toggle="tab" data-atab="bayesian" data-i18n="admin.tab_bayesian">Rede Bayesiana</a></li>
                    <li><a href="#aat-perf-evolution" data-toggle="tab" data-atab="performance-evolution" data-i18n="admin.tab_performance_evolution">Evolução do Desempenho</a></li>
                    <li><a href="#aat-diag" data-toggle="tab" data-atab="diagnostic" data-i18n="admin.tab_diagnostic">Diagnóstico IA</a></li>
                </ul>
                <div class="tab-content" style="margin-top:15px">
                    <div class="tab-pane active" id="aat-class-errors">
                        <div id="admin-class-errors-container" style="width:100%;height:500px;background:#fff;border-radius:6px"></div>
                    </div>
                    <div class="tab-pane" id="aat-student-compare">
                        <div id="admin-student-compare-container" style="width:100%;background:#fff;border-radius:6px"></div>
                    </div>
                    <div class="tab-pane" id="aat-repeated-errors">
                        <div id="admin-repeated-errors-container" style="width:100%;background:#fff;border-radius:6px"></div>
                    </div>
                    <div class="tab-pane" id="aat-neo4j-graph">
                        <div class="row">
                            <div class="col-md-8">
                                <div id="admin-neo4j-graph-container" style="width:100%;height:560px;background:#fff;border-radius:6px"></div>
                            </div>
                            <div class="col-md-4">
                                <div id="node-info-panel" style="display:none"></div>
                            </div>
                        </div>
                        <div class="alert alert-info" style="margin-top:12px; font-size:12px" data-i18n="admin.neo4j_graph_hint">
                            Selecione um aluno no filtro acima e clique em "Filtrar". Losangos vermelhos são erros cometidos pelo aluno, ligados
                            ao conceito de origem; o anel laranja tracejado marca um conceito que é pré-requisito de outro e ainda não foi dominado.
                            Clique num conceito para ver seus pré-requisitos pendentes.
                        </div>
                    </div>
                    <div class="tab-pane" id="aat-bayes">
                        <div id="admin-bayesian-container" style="width:100%;height:560px;background:#fff;border-radius:6px"></div>
                        <div class="alert alert-info" style="margin-top:12px; font-size:12px" data-i18n="admin.bayes_tip">
                            Setas verdes = alta probabilidade condicional de erro em cascata; vermelhas = baixa.
                            Use "Recalcular Rede Bayesiana" após novos erros serem registrados.
                        </div>
                    </div>
                    <div class="tab-pane" id="aat-perf-evolution">
                        <div id="admin-errors-evolution-container" style="width:100%;height:320px;background:#fff;border-radius:6px"></div>
                        <div id="admin-hits-evolution-container" style="width:100%;height:320px;background:#fff;border-radius:6px;margin-top:16px"></div>
                    </div>
                    <div class="tab-pane" id="aat-diag">
                        <div style="width:100%;background:#fff;border-radius:6px;padding:16px">
                            <div id="admin-diag-controls" style="margin-bottom:14px"></div>
                            <div id="admin-diag-content">
                                <div class="alert alert-info">Carregando diagnóstico...</div>
                            </div>
                        </div>
                        <div class="alert alert-info" style="margin-top:12px; font-size:12px">
                            Diagnóstico gerado sob demanda por IA a partir dos números reais do BKT e dos erros
                            registrados — a IA nunca calcula estatística, só interpreta o que já foi calculado.
                            Sem turma selecionada no filtro, o diagnóstico cobre todo o sistema.
                        </div>
                    </div>
                </div>
            </div>
