# Estrutura do código (CodeIgniter 3.1.13)

Revisão de 2026-12-04.

## Onde fica cada coisa

| Pasta | Conteúdo |
|---|---|
| `app/application/controllers/` | Um subdiretório por perfil (`admin`, `diretor`, `professor`, `student`), `api/` (APIs), `api/v1/` (REST com JWT), `cli/` |
| `app/application/libraries/services/` | Regras de negócio |
| `app/application/libraries/domain/` | Funções de domínio sobre frações e erros (antes em `php/ia-fraction/` e `php/shared/`) |
| `app/application/libraries/tutor/`, `rag/` | Classes puras do Tutor IA e do RAG (cobertas por testes) |
| `app/application/models/repositories/` | Acesso a dados |
| `app/application/views/` | Páginas, por perfil |
| `php/` | Só o que ainda é usado fora do CodeIgniter: `env_loader.php`, `config.php` (scripts de manutenção), `maintenance/`, `sql/` |
| `_legado/` | Código antigo desativado (bloqueado na web). Pode ser apagado depois de um período de uso sem problemas |

## O que foi para `_legado/`

- `php/auth`, `php/admin`, `php/professor`, `php/student`, `php/api`, `php/save.php`, `php/setup.php`,
  `php/auth_middleware.php`, `php/i18n_head.php`, `php/README.md`: versão anterior ao CodeIgniter
  (a pasta `php/` já era bloqueada na web).
- `index.php` da raiz: entrada antiga do jogo (a atual é `index.html`).
- `views/welcome_message.php`: página de exemplo do CodeIgniter.

Cópia do código anterior à reorganização: `C:\xampp\backups_ifracoes\codigo_antes_reorganizacao_2026-12-04.zip`.

## Pendências sugeridas (ainda não feitas)

1. **Modelos duplicados:** `models/User_model`, `Classes_model`, `Enrollments_model` convivem com
   `repositories/User_repository`, `Class_repository`, `Enrollment_repository`.
2. **SQL em controllers:** `diretor/Supervisao`, `Auth`, `admin/Security`, `admin/Users`, `api/Graph_kt` e outros
   consultam o banco direto; mover para repositórios.
3. **Arquivo grande demais:** `services/GraphKt_service.php` (mais de 2.000 linhas) pode ser dividido por assunto.
4. **Duas APIs com funções parecidas:** as rotas por perfil e `api/v1/`. Verificar quem usa `api/v1` antes de unificar.
5. **`libraries/domain/`:** são funções soltas; podem virar classes ou helpers.
