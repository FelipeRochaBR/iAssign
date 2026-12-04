<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/userguide3/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
$route['default_controller'] = 'auth/login';
$route['404_override'] = '';
$route['translate_uri_dashes'] = FALSE;

/*
 * iFrações — rotas explícitas
 * (o front-end estático continua em ../welcome.html, ../login.html etc.;
 *  este app/ concentra só o backend que antes vivia em php/)
 */

// Autenticação
$route['auth/login']            = 'auth/do_login';
$route['auth/register']         = 'auth/do_register';
$route['auth/logout']           = 'auth/do_logout';
$route['auth/change_password']  = 'auth/do_change_password';
$route['auth/current_user']     = 'auth/current_user';
$route['auth/mfa_status']       = 'auth/mfa_status';
$route['auth/mfa_setup']        = 'auth/mfa_setup';
$route['auth/mfa_enable']       = 'auth/mfa_enable';
$route['auth/mfa_disable']      = 'auth/mfa_disable';

// Páginas por papel
// (Nota: no CI3, um controller de topo "Professor.php" e uma subpasta "professor/"
//  não podem coexistir com o mesmo nome — o roteador trata o 1º segmento como
//  subpasta assim que ela existe. Por isso TODOS os controllers do professor,
//  tanto páginas quanto APIs, vivem dentro de controllers/professor/.)
$route['professor/dashboard']   = 'professor/dashboard/index';
$route['professor/analise-erros'] = 'professor/dashboard/analise_erros';
$route['professor/trilha']        = 'professor/dashboard/trilha';
$route['professor/historico']     = 'professor/dashboard/historico';
$route['professor/tutor']         = 'professor/dashboard/tutor';
$route['professor/desempenho-individual/(:num)'] = 'professor/dashboard/desempenho_individual/$1';
$route['professor/turma']       = 'professor/turma/index';
$route['professor/matricula']   = 'professor/matricula/index';
$route['professor/materiais']   = 'professor/materiais/index';
$route['admin/dashboard']       = 'admin/dashboard/index';
$route['diretor/dashboard']     = 'diretor/dashboard/index';
$route['diretor/classes/(:any)'] = 'diretor/classes/$1';
$route['diretor/supervisao/(:any)'] = 'diretor/supervisao/$1';
$route['student/dashboard']     = 'student/dashboard/index';

// APIs do professor
$route['professor/classes/(:any)']       = 'professor/classes/$1';
$route['professor/students/(:any)']      = 'professor/students/$1';
$route['professor/analytics/(:any)']     = 'professor/analytics/$1';
$route['professor/class_analytics']      = 'professor/class_analytics/index';
$route['professor/materiais/(:any)']     = 'professor/materiais/$1';

// APIs do admin
$route['admin/users/(:any)']       = 'admin/users/$1';
$route['admin/analytics/(:any)']   = 'admin/analytics/$1';
$route['admin/backup/(:any)']      = 'admin/backup/$1';
$route['admin/system_stats']       = 'admin/system_stats/index';
$route['admin/security/(:any)']    = 'admin/security/$1';

// APIs do aluno
$route['student/my_classes']        = 'student/my_classes/index';
$route['student/stats']             = 'student/stats/index';
$route['student/recent_activities'] = 'student/recent_activities/index';
$route['student/game_performance']  = 'student/game_performance/index';
$route['student/wrong_exercises']   = 'student/wrong_exercises/index';

// APIs compartilhadas (jogo, importação)
$route['save']                       = 'save/index';
$route['api/knowledge_graph/(:any)'] = 'api/knowledge_graph/$1';
$route['api/tutor_ia/(:any)']        = 'api/tutor_ia/$1';
// A grafia do destino tem de bater com o arquivo (Neo4jTutor.php): Linux diferencia maiúsculas.
$route['api/neo4j_tutor/(:any)']     = 'api/Neo4jTutor/$1';
$route['api/graph_kt/(:any)']        = 'api/graph_kt/$1';
$route['api/import_csv']             = 'api/import_csv/index';

/*
 * API REST versionada (api/v1/*) — camada Controllers/Services/Repositories,
 * autenticação JWT. Único ponto de entrada pensado para Web, Mobile e Moodle.
 */
$route['api/v1/auth/(:any)']              = 'api/v1/auth/$1';

$route['api/v1/users']                    = 'api/v1/users/collection';
$route['api/v1/users/(:num)']             = 'api/v1/users/item/$1';

$route['api/v1/classes']                  = 'api/v1/classes/collection';
$route['api/v1/classes/(:num)']           = 'api/v1/classes/item/$1';
$route['api/v1/classes/(:num)/students']            = 'api/v1/classes/students/$1';
$route['api/v1/classes/(:num)/available-students']  = 'api/v1/classes/available_students/$1';
$route['api/v1/classes/(:num)/enrollments']         = 'api/v1/classes/enroll/$1';
$route['api/v1/classes/(:num)/stats']               = 'api/v1/classes/stats/$1';

$route['api/v1/enrollments/(:num)']       = 'api/v1/enrollments/item/$1';

$route['api/v1/game-results']                 = 'api/v1/game_results/collection';
$route['api/v1/game-results/stats']           = 'api/v1/game_results/stats';
$route['api/v1/game-results/performance']     = 'api/v1/game_results/performance';
$route['api/v1/game-results/recent']          = 'api/v1/game_results/recent';
$route['api/v1/game-results/wrong-exercises'] = 'api/v1/game_results/wrong_exercises';

$route['api/v1/analytics/filters']              = 'api/v1/analytics/filters';
$route['api/v1/analytics/class-errors']         = 'api/v1/analytics/class_errors';
$route['api/v1/analytics/student-errors']       = 'api/v1/analytics/student_errors';
$route['api/v1/analytics/repeated-errors']      = 'api/v1/analytics/repeated_errors';
$route['api/v1/analytics/knowledge-graph']      = 'api/v1/analytics/knowledge_graph';
$route['api/v1/analytics/bayesian-recompute']   = 'api/v1/analytics/bayesian_recompute';

$route['api/v1/knowledge-graph']          = 'api/v1/knowledge_graph/index';
$route['api/v1/knowledge-graph/bayesian'] = 'api/v1/knowledge_graph/bayesian';

// APIs REST — Bayesian Knowledge Tracing (domínio por aluno/turma/sistema)
$route['api/v1/bkt/params']       = 'api/v1/bkt/params';
$route['api/v1/bkt/student']      = 'api/v1/bkt/student';
$route['api/v1/bkt/class/(:num)'] = 'api/v1/bkt/class_mastery/$1';
$route['api/v1/bkt/system']       = 'api/v1/bkt/system_mastery';
$route['api/v1/bkt/game-locks']   = 'api/v1/bkt/game_locks';

// APIs REST — análise complementar por LLM (classificação, padrões, sugestões, diagnóstico)
$route['api/v1/llm-analysis/classify-error/(:num)'] = 'api/v1/llm_analysis/classify_error/$1';
$route['api/v1/llm-analysis/patterns']              = 'api/v1/llm_analysis/patterns';
$route['api/v1/llm-analysis/diagnostic']            = 'api/v1/llm_analysis/diagnostic';
$route['api/v1/llm-analysis/relationship-suggestions']                = 'api/v1/llm_analysis/relationship_suggestions';
$route['api/v1/llm-analysis/relationship-suggestions/(:num)/approve'] = 'api/v1/llm_analysis/approve_suggestion/$1';
$route['api/v1/llm-analysis/relationship-suggestions/(:num)/reject']  = 'api/v1/llm_analysis/reject_suggestion/$1';

// APIs REST — backup & restore (admin)
$route['api/v1/backup/status']         = 'api/v1/backup/status';
$route['api/v1/backup/export']         = 'api/v1/backup/export';
$route['api/v1/backup/list']           = 'api/v1/backup/list';
$route['api/v1/backup/download']       = 'api/v1/backup/download';
$route['api/v1/backup/save']           = 'api/v1/backup/save';
$route['api/v1/backup/restore-file']   = 'api/v1/backup/restore_file';
$route['api/v1/backup/restore-upload'] = 'api/v1/backup/restore_upload';
$route['api/v1/backup/delete']         = 'api/v1/backup/delete';
