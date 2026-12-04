
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

INSERT  IGNORE INTO `knowledge_graph_nodes` (`id`, `label`, `description`, `concept_type`, `level`, `is_active`, `created_at`) VALUES (1,'Conceito de Fração','Uma fração representa uma parte de um inteiro.','básico',1,1,'2026-07-19 17:05:31'),(2,'Numerador','O número de cima: indica quantas partes foram tomadas.','básico',1,1,'2026-07-19 17:05:31'),(3,'Denominador','O número de baixo: em quantas partes iguais dividimos.','básico',1,1,'2026-07-19 17:05:31'),(4,'Frações Unitárias','Frações com numerador igual a 1 (ex.: 1/2, 1/3, 1/4).','básico',2,1,'2026-07-19 17:05:31'),(5,'Frações Próprias','Frações em que o numerador é menor que o denominador.','básico',2,1,'2026-07-19 17:05:31'),(6,'Adição de Frações','Como somar frações com mesmo ou diferentes denominadores.','intermediário',3,1,'2026-07-19 17:05:31'),(7,'Subtração de Frações','Como subtrair frações com mesmo ou diferentes denominadores.','intermediário',3,1,'2026-07-19 17:05:31'),(8,'Equivalência de Frações','Frações que representam o mesmo valor (ex.: 1/2 = 2/4).','intermediário',3,1,'2026-07-19 17:05:31'),(9,'Comparação de Frações','Descobrir qual fração é maior usando o denominador comum.','intermediário',3,1,'2026-07-19 17:05:31'),(10,'MMC e Denominador Comum','Usar o Mínimo Múltiplo Comum (MMC) para somar frações com denominadores diferentes.','intermediário',4,1,'2026-07-19 17:05:31'),(11,'Frações no Plano','Representar frações na reta numérica e no plano.','intermediário',4,1,'2026-07-19 17:05:31'),(12,'Frações Mistas','Combinação de um número inteiro com uma fração (ex.: 1 1/2, lido «um inteiro e um meio»).','avançado',5,1,'2026-07-19 17:05:31'),(13,'Multiplicação de Frações','Multiplicar numerador por numerador e denominador por denominador.','avançado',5,1,'2026-07-19 17:05:31'),(14,'Divisão de Frações','Dividir frações multiplicando pela fração inversa.','avançado',5,1,'2026-07-19 17:05:31'),(15,'Frações e Porcentagem','Relação entre fração, decimal e porcentagem.','avançado',6,1,'2026-07-19 17:05:31');

INSERT  IGNORE INTO `knowledge_graph_edges` (`id`, `source_node_id`, `target_node_id`, `relationship_type`, `weight`) VALUES (1,1,2,'pré-requisito',1),(2,1,3,'pré-requisito',1),(3,2,4,'permite',0.9),(4,3,4,'permite',0.9),(5,4,5,'subtipo',0.8),(6,5,6,'permite',0.85),(7,5,7,'permite',0.85),(8,5,8,'permite',0.9),(9,5,9,'permite',0.8),(10,8,9,'suporta',0.75),(11,9,10,'leva-a',0.7),(12,10,6,'necessário-para',0.95),(13,10,7,'necessário-para',0.95),(14,6,12,'permite',0.8),(15,7,12,'permite',0.75),(16,5,11,'permite',0.7),(17,6,13,'pré-requisito',0.7),(18,13,14,'pré-requisito',0.85),(19,8,15,'relaciona',0.65),(20,9,15,'relaciona',0.6);

INSERT  IGNORE INTO `bkt_skill_params` (`concept_id`, `p_l0`, `p_t`, `p_g`, `p_s`, `updated_at`) VALUES (1,0.5,0.25,0.3,0.1,'2026-07-19 17:05:31'),(2,0.5,0.25,0.3,0.1,'2026-07-19 17:05:31'),(3,0.5,0.25,0.3,0.1,'2026-07-19 17:05:31'),(4,0.5,0.25,0.3,0.1,'2026-07-19 17:05:31'),(5,0.5,0.25,0.3,0.1,'2026-07-19 17:05:31'),(6,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(7,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(8,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(9,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(10,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(11,0.35,0.2,0.25,0.12,'2026-07-19 17:05:31'),(12,0.25,0.15,0.2,0.15,'2026-07-19 17:05:31'),(13,0.25,0.15,0.2,0.15,'2026-07-19 17:05:31'),(14,0.25,0.15,0.2,0.15,'2026-07-19 17:05:31'),(15,0.25,0.15,0.2,0.15,'2026-07-19 17:05:31');
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

