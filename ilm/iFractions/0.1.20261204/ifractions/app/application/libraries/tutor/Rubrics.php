<?php
/**
 * IfrTutor_Rubrics — contratos didáticos e rubricas por conceito (Tutor.md, itens 1, 2 e 4).
 *
 * Para cada conceito: conhecimento prévio, concepção equivocada típica, representações válidas, perguntas
 * discriminativas (diagnóstico), contraexemplo, critério de domínio e o erro que NÃO pode ser aceito; mais as
 * hipóteses de causa do erro (com sinais no texto do aluno, nos 5 idiomas) e os critérios da rubrica de avaliação.
 * A rubrica avalia a resposta SEM usar o LLM: justificativa, representação, exatidão numérica, contraexemplo e cópia.
 * Classe PURA (testada em tests/tutor/run.php).
 */
class IfrTutor_Rubrics {

    /** Hipóteses de causa do erro (item 1). sinais: expressões (texto sem acentos, minúsculo) que denunciam a hipótese. */
    const CAUSES = [
        'ideia_conceitual'      => ['pt' => 'erro de ideia (o conceito não está claro)', 'sinais' => '/nao sei o que|nao entendo|what is a fraction|no entiendo|je ne comprends pas|non capisco|nao sei como/u'],
        'leitura_figura'        => ['pt' => 'leitura da figura', 'sinais' => '/figura|desenho|imagem|barra|picture|figure|dibujo|dessin|disegno|contei|counted|conte/u'],
        'inteiro_errado'        => ['pt' => 'escolha do inteiro errado', 'sinais' => '/inteiro|whole|entero|entier|intero|tudo|all of it/u'],
        'num_den_trocados'      => ['pt' => 'numerador e denominador confundidos', 'sinais' => '/(numerador|denominador|numerator|denominator|numerateur|denominateur|numeratore|denominatore).{0,40}(trocei|invertido|swap|mixed up|confund|invers)|em cima|embaixo|top number|bottom number|arriba|abajo|en haut|en bas|sopra|sotto/u'],
        'partes_desiguais'      => ['pt' => 'partes desiguais tratadas como iguais', 'sinais' => '/partes (diferentes|desiguais|de tamanho)|tamanhos diferentes|unequal|not equal parts|different size|partes (diferentes|desiguales)|parts inegales|parti diverse/u'],
        'denominadores_dif'     => ['pt' => 'denominadores diferentes', 'sinais' => '/denominadores diferentes|different denominators|denominadores distintos|denominateurs differents|denominatori diversi|somei os denominadores|added the denominators|sume los denominadores/u'],
        'calculo_errado'        => ['pt' => 'procedimento certo com cálculo errado', 'sinais' => '/errei a conta|erro de calculo|calculation mistake|me equivoque en la cuenta|erreur de calcul|errore di calcolo|conta errada/u'],
        'chute'                 => ['pt' => 'chute ou falta de atenção', 'sinais' => '/chutei|sem querer|nao prestei atencao|guess|guessed|adivine|au hasard|a caso|distraido|distracted/u'],
        'unidade'               => ['pt' => 'erro de unidade', 'sinais' => '/unidade|unit|unidad|unite|unita|metros|litros|reais|centimetros/u'],
        'prerequisito'          => ['pt' => 'dificuldade anterior não resolvida', 'sinais' => '/(nunca|sempre) (entendi|tive dificuldade)|never understood|nunca entendi|jamais compris|mai capito|desde o inicio/u'],
    ];

    /** Rubrica genérica (critérios com sinais multilíngues; texto sem acentos, minúsculo). */
    const CRITERIA = [
        'justificativa' => '/\b(porque|pois|por que|ja que|como|entao|portanto|because|since|so|therefore|porque|pues|ya que|por lo tanto|parce que|car|donc|perche|poiche|quindi)\b/u',
        'partes_iguais' => '/partes? iguais|mesmo tamanho|equal parts|same size|partes? iguales|mismo tamano|parts? egales|meme taille|parti uguali|stessa dimensione/u',
        'mesmo_valor'   => '/mesmo valor|mesma quantidade|valem o mesmo|representam o mesmo|same value|same amount|equal value|mismo valor|misma cantidad|meme valeur|stesso valore|uguale valore/u',
        'mult_mesmo'    => '/multiplic\w* (o )?(numerador|cima).{0,40}(denominador|baixo).{0,40}(mesmo|igual)|mesmo numero|same number|mismo numero|meme nombre|stesso numero|multiplied both|multiplicando os dois|multiplica(r|ndo) (em cima|os dois)/u',
        'denom_comum'   => '/denominador(es)? comum|common denominator|denominador(es)? comun|denominateur(s)? commun|denominatore comune|mmc|mcm|ppcm|lcm/u',
        'numerador'     => '/numerador|numerator|numerateur|numeratore|partes? (que )?(pintad|pegu|tomad|escolhid)|painted parts|taken parts/u',
        'denominador'   => '/denominador|denominator|denominateur|denominatore|partes? (do )?(inteiro|total)|parts (of|in) the whole|total (de )?partes/u',
        'inverter'      => '/inverso|inverte|inverter|reciproc|invert|flip|inverse|inversa|rovescia/u',
        'multiplicar_cima_baixo' => '/multiplic\w*.{0,30}(numerador|cima).{0,60}(denominador|baixo)|multiplic\w* (os )?numeradores|multiply (the )?numerators|multiplic\w* (los )?numeradores|multiplie les numerateurs|moltiplica i numeratori/u',
        'inteiros_resto'=> '/inteiros?.{0,30}(e|mais|\+).{0,30}(fracao|sobra|resto)|whole.{0,30}(and|plus).{0,30}(fraction|remainder)|enteros?.{0,30}(y|mas).{0,30}(fraccion|resto)|entiers?.{0,30}(et).{0,30}(fraction|reste)|interi.{0,30}(e).{0,30}(frazione|resto)|dividi\w* (o )?numerador|divid\w* (the )?numerator/u',
        'zero_um'       => '/entre 0 e 1|between 0 and 1|entre 0 y 1|entre 0 et 1|tra 0 e 1|a partir do zero|from zero|desde el cero|depuis zero|a partire da zero|reta|number line|recta|droite|retta/u',
        'contraexemplo' => '/\b(mas|porem|nao e|nao seria|diferente de|but|however|not|unlike|pero|sin embargo|mais|cependant|ma|tuttavia)\b.{0,60}\d\s*\/\s*\d|\d\s*\/\s*\d.{0,40}(nao|not|no|non|ne)\s+(e|is|es|est|è|equivale|equals)/u',
        'pedido_resposta' => '/^(e|is|es|est|è)?\s*\d+\s*\/\s*\d+\s*\??$/u',   // "é 1/2?" — só o resultado
    ];

    /**
     * Contratos por conceito. Chave = tipo de FractionMath::kind_for_concept().
     * criterios: critérios (de CRITERIA) esperados para "total"; minimo: quantos precisam aparecer (além do número, se houver).
     */
    const CONTRACTS = [
        'conceito' => [
            'previo' => 'Ideia de inteiro e de partes.', 'misconcepcao' => 'Contar as partes sem exigir que sejam IGUAIS.',
            'representacoes' => 'barra, círculo (pizza), conjunto de objetos', 'exemplos' => 'pizza em 4 partes; barra de chocolate; 3 de 8 bolas',
            'discriminativa' => 'Se uma pizza é cortada em 4 pedaços de tamanhos bem diferentes, cada pedaço é 1/4? Por quê?',
            'contraexemplo' => 'Partes de tamanhos diferentes não representam 1/n.', 'dominio' => 'Explica que as partes precisam ser iguais e identifica a fração de uma figura nova.',
            'inaceitavel' => 'Aceitar partes desiguais como frações iguais.', 'criterios' => ['partes_iguais', 'justificativa'], 'minimo' => 1],
        'partes' => [
            'previo' => 'Contar e dividir um inteiro em partes iguais.', 'misconcepcao' => 'Trocar numerador e denominador ou contar as partes vazias.',
            'representacoes' => 'barra pintada, círculo, reta numérica', 'exemplos' => '3 de 5 partes pintadas; 1 de 8',
            'discriminativa' => 'Numa figura com 5 partes iguais e 3 pintadas, qual número diz "quantas partes tem o inteiro" e qual diz "quantas foram pintadas"?',
            'contraexemplo' => '3/5 e 5/3 não são a mesma fração.', 'dominio' => 'Nomeia numerador e denominador e aplica em figuras novas.',
            'inaceitavel' => 'Dizer que o denominador conta as partes pintadas.', 'criterios' => ['numerador', 'denominador'], 'minimo' => 2],
        'unitaria' => [
            'previo' => 'Frações como partes iguais do inteiro.', 'misconcepcao' => 'Achar que 1/8 é maior que 1/4 porque 8 é maior que 4.',
            'representacoes' => 'barras alinhadas, reta numérica', 'exemplos' => '1/2, 1/3, 1/4, 1/8',
            'discriminativa' => 'Entre 1/4 e 1/8 de uma mesma pizza, qual pedaço é maior? O que acontece com o tamanho quando há mais partes?',
            'contraexemplo' => 'Mais partes iguais no mesmo inteiro significam partes menores.', 'dominio' => 'Ordena frações unitárias justificando pelo tamanho das partes.',
            'inaceitavel' => 'Maior denominador = maior fração unitária.', 'criterios' => ['partes_iguais', 'justificativa'], 'minimo' => 1],
        'propria' => [
            'previo' => 'Numerador, denominador e comparação com o inteiro.', 'misconcepcao' => 'Achar que toda fração é menor que 1.',
            'representacoes' => 'barra completa, reta numérica passando do 1', 'exemplos' => '3/4 (própria), 5/4 (imprópria)',
            'discriminativa' => 'Se você pega 5 pedaços de uma pizza cortada em 4, dá menos ou mais que uma pizza inteira?',
            'contraexemplo' => '5/4 é maior que 1 inteiro.', 'dominio' => 'Classifica frações e justifica comparando numerador e denominador.',
            'inaceitavel' => 'Afirmar que o numerador nunca passa do denominador.', 'criterios' => ['justificativa', 'numerador'], 'minimo' => 1],
        'equivalencia' => [
            'previo' => 'Partes iguais; multiplicação e divisão.', 'misconcepcao' => 'Somar o mesmo número em cima e embaixo, ou achar que frações equivalentes são "diferentes".',
            'representacoes' => 'barras alinhadas, reta numérica, círculo', 'exemplos' => '1/2 = 2/4 = 4/8; 2/3 = 4/6',
            'discriminativa' => '1/2 e 2/4 são a mesma quantidade de pizza? E 1/2 e 2/3? Como você confere?',
            'contraexemplo' => '2/3 não é equivalente a 1/2 (somar 1 em cima e embaixo muda o valor).', 'dominio' => 'Gera e reconhece frações equivalentes multiplicando/dividindo os dois termos pelo mesmo número e explica por quê.',
            'inaceitavel' => 'Aceitar que somar o mesmo número aos dois termos mantém o valor.', 'criterios' => ['mesmo_valor', 'mult_mesmo', 'justificativa'], 'minimo' => 1],
        'comparacao' => [
            'previo' => 'Equivalência e denominador comum.', 'misconcepcao' => 'Comparar só os numeradores (ou só os denominadores).',
            'representacoes' => 'barras alinhadas, reta numérica', 'exemplos' => '2/5 e 3/8; 3/4 e 5/6',
            'discriminativa' => 'Para comparar 2/5 e 3/8, olhar só o 2 e o 3 resolve? O que você precisa deixar igual nas duas frações?',
            'contraexemplo' => '1/3 > 1/4 embora 4 > 3.', 'dominio' => 'Compara usando denominador comum ou figura e justifica.',
            'inaceitavel' => 'Maior numerador = maior fração, sem olhar o denominador.', 'criterios' => ['denom_comum', 'justificativa'], 'minimo' => 1],
        'mmc' => [
            'previo' => 'Múltiplos e divisores; equivalência.', 'misconcepcao' => 'Multiplicar os denominadores sempre (denominador comum gigante) ou usar o MDC.',
            'representacoes' => 'lista de múltiplos, barras divididas', 'exemplos' => 'mmc(4,6)=12; mmc(3,5)=15',
            'discriminativa' => 'Qual é o menor número que 4 e 6 dividem exatamente? É sempre 4×6?',
            'contraexemplo' => 'mmc(4,6)=12 e não 24.', 'dominio' => 'Acha o mmc de dois números e o usa como denominador comum.',
            'inaceitavel' => 'Confundir mmc com mdc.', 'criterios' => ['denom_comum', 'justificativa'], 'minimo' => 0],
        'soma' => [
            'previo' => 'Equivalência e denominador comum.', 'misconcepcao' => 'Somar numeradores E denominadores (1/2 + 1/3 = 2/5).',
            'representacoes' => 'barras alinhadas, círculos', 'exemplos' => '2/7 + 3/7; 1/2 + 1/3',
            'discriminativa' => '1/2 + 1/2 dá 2/4? Quantas pizzas inteiras você tem se juntar duas metades?',
            'contraexemplo' => '1/2 + 1/2 = 1, não 2/4.', 'dominio' => 'Soma com denominadores iguais e diferentes e explica por que o denominador comum é necessário.',
            'inaceitavel' => 'Somar os denominadores.', 'criterios' => ['denom_comum', 'partes_iguais', 'justificativa'], 'minimo' => 1],
        'subtracao' => [
            'previo' => 'Soma de frações e denominador comum.', 'misconcepcao' => 'Subtrair numeradores e denominadores separadamente.',
            'representacoes' => 'barras alinhadas', 'exemplos' => '5/6 − 2/6; 3/4 − 1/3',
            'discriminativa' => '3/4 − 1/4 dá 2/0? O que acontece com o tamanho das partes quando você tira pedaços?',
            'contraexemplo' => '3/4 − 1/4 = 2/4, não 2/0.', 'dominio' => 'Subtrai frações com denominadores diferentes e justifica.',
            'inaceitavel' => 'Subtrair os denominadores.', 'criterios' => ['denom_comum', 'partes_iguais', 'justificativa'], 'minimo' => 1],
        'multiplicacao' => [
            'previo' => 'Fração de um inteiro; multiplicação de naturais.', 'misconcepcao' => 'Achar que multiplicar sempre aumenta o resultado.',
            'representacoes' => 'retângulo dividido em linhas e colunas', 'exemplos' => '1/2 × 1/3; 3/4 × 2/5',
            'discriminativa' => 'Pegar metade de 1/3 de pizza dá mais ou menos que 1/3? Como você mostra isso num retângulo?',
            'contraexemplo' => '1/2 × 1/3 = 1/6, menor que os dois fatores.', 'dominio' => 'Multiplica e explica como "fração de uma fração".',
            'inaceitavel' => 'Usar denominador comum na multiplicação como se fosse soma.', 'criterios' => ['multiplicar_cima_baixo', 'justificativa'], 'minimo' => 1],
        'divisao' => [
            'previo' => 'Multiplicação de frações e inverso.', 'misconcepcao' => 'Dividir numerador por numerador e denominador por denominador sem entender, ou achar que dividir sempre diminui.',
            'representacoes' => 'barras repartidas, "quantas vezes cabe"', 'exemplos' => '1/2 ÷ 1/4; 3/4 ÷ 1/8',
            'discriminativa' => 'Quantos pedaços de 1/4 cabem em 1/2 pizza? Esse resultado é maior ou menor que 1/2?',
            'contraexemplo' => '1/2 ÷ 1/4 = 2 (aumenta).', 'dominio' => 'Divide usando o inverso e explica com "quantas vezes cabe".',
            'inaceitavel' => 'Inverter a primeira fração.', 'criterios' => ['inverter', 'justificativa'], 'minimo' => 1],
        'mista' => [
            'previo' => 'Frações impróprias e divisão com resto.', 'misconcepcao' => 'Escrever 7/4 como 7 inteiros e 4, ou esquecer o resto.',
            'representacoes' => 'barras completas + parte, reta numérica', 'exemplos' => '7/4 = 1 3/4; 11/3 = 3 2/3',
            'discriminativa' => 'Com 7 pedaços de 1/4, quantas pizzas inteiras você completa e quantos pedaços sobram?',
            'contraexemplo' => '7/4 não é 7 inteiros.', 'dominio' => 'Converte entre imprópria e mista nos dois sentidos.',
            'inaceitavel' => 'Perder o resto da divisão.', 'criterios' => ['inteiros_resto', 'justificativa'], 'minimo' => 0],
        'porcentagem' => [
            'previo' => 'Equivalência e frações decimais.', 'misconcepcao' => 'Achar que 1/4 é 14% ou 25 por cento sem ligar ao "de cem".',
            'representacoes' => 'grade de 100, barra', 'exemplos' => '1/2 = 50%; 1/4 = 25%',
            'discriminativa' => 'Se você dividir 1 inteiro em 100 partes iguais, quantas partes forma 1/4?',
            'contraexemplo' => '1/4 não é 4%.', 'dominio' => 'Converte fração em porcentagem justificando com 100 partes.',
            'inaceitavel' => 'Trocar numerador por porcentagem.', 'criterios' => ['mesmo_valor', 'justificativa'], 'minimo' => 0],
        'plano' => [
            'previo' => 'Reta numérica e partes iguais.', 'misconcepcao' => 'Marcar a fração pela posição das marcas em vez de contar partes iguais a partir do zero.',
            'representacoes' => 'reta numérica de 0 a 1, plano cartesiano', 'exemplos' => '3/4 na reta; (1/2, 1/4) no plano',
            'discriminativa' => 'Entre 0 e 1 dividido em 4 partes iguais, quantas partes você conta a partir do zero para chegar a 3/4?',
            'contraexemplo' => 'A marca do meio da reta é 1/2 só se as partes forem iguais.', 'dominio' => 'Localiza frações na reta e no plano contando partes iguais.',
            'inaceitavel' => 'Contar a partir do 1 ou ignorar a igualdade das partes.', 'criterios' => ['zero_um', 'partes_iguais'], 'minimo' => 1],
    ];

    public static function contract(string $kind): array {
        return self::CONTRACTS[isset(self::CONTRACTS[$kind]) ? $kind : 'conceito'];
    }

    /** Hipótese de causa do erro que o texto do aluno indica (ou null). */
    public static function diagnose(string $text): ?string {
        $t = IfrTutor_FractionMath::fold($text);
        foreach (self::CAUSES as $id => $c) if (preg_match($c['sinais'], $t)) return $id;
        return null;
    }

    /**
     * Rubrica da resposta (independente do LLM).
     * @param bool|null $numeric resultado de FractionMath::verify (null = sem problema numérico a verificar)
     * @return array{criteria:array,hits:int,numeric:?bool,justified:bool,only_result:bool,copied:bool,level:string,detail:string}
     */
    public static function evaluate(string $kind, string $answer, ?bool $numeric = null, ?string $tutorQuestion = null): array {
        $c = self::contract($kind);
        $t = IfrTutor_FractionMath::fold($answer);
        $words = preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY);
        $hits = []; $count = 0;
        foreach ($c['criterios'] as $name) {
            $ok = isset(self::CRITERIA[$name]) && preg_match(self::CRITERIA[$name], $t) === 1;
            $hits[$name] = $ok; if ($ok) $count++;
        }
        $justified = preg_match(self::CRITERIA['justificativa'], $t) === 1 || $count >= 1 || count($words) >= 12;
        $onlyResult = preg_match(self::CRITERIA['pedido_resposta'], trim($t)) === 1 || (count($words) <= 3 && preg_match('/\d/', $t));
        $copied = false;
        if ($tutorQuestion !== null && count($words) >= 6) {
            $q = IfrTutor_FractionMath::fold($tutorQuestion);
            $qw = array_unique(preg_split('/\W+/u', $q, -1, PREG_SPLIT_NO_EMPTY));
            $same = 0; foreach ($words as $w) if (mb_strlen($w) > 1 && in_array($w, $qw, true)) $same++;
            $copied = $same / max(1, count($words)) > 0.8;
        }
        $needed = (int) $c['minimo'];
        $reasoned = $count >= max(1, $needed) || ($needed === 0 && $justified && count($words) >= 8);
        $counter = preg_match(self::CRITERIA['contraexemplo'], $t) === 1;

        if ($copied || (count($words) < 2 && $numeric !== true)) $level = 'insuficiente';
        elseif ($numeric === false) $level = 'insuficiente';
        elseif ($onlyResult && !$reasoned) $level = $numeric === true ? 'parcial' : 'insuficiente';    // "é 1/2?" ou só o resultado
        elseif ($reasoned && ($numeric !== false)) $level = ($numeric === true || $numeric === null) ? 'total' : 'parcial';
        else $level = ($numeric === true || $justified) ? 'parcial' : 'insuficiente';
        return ['criteria' => $hits, 'hits' => $count, 'numeric' => $numeric, 'justified' => $justified, 'only_result' => $onlyResult,
                'copied' => $copied, 'counterexample' => $counter, 'level' => $level,
                'detail' => json_encode(['criteria' => $hits, 'numeric' => $numeric, 'only_result' => $onlyResult, 'copied' => $copied])];
    }

    /**
     * Combina a avaliação do LLM com a da rubrica, de forma CONSERVADORA: "total" só se os dois concordarem;
     * a rubrica nunca sobe o que o LLM avaliou como insuficiente, e uma conta errada (verificação numérica) derruba o resultado.
     */
    public static function combine(string $llm, array $rubric): string {
        $rank = ['insuficiente' => 0, 'parcial' => 1, 'total' => 2];
        if ($rubric['numeric'] === false) return 'insuficiente';
        $lvl = min($rank[$llm] ?? 0, $rank[$rubric['level']] ?? 0);
        return array_search($lvl, $rank, true);
    }
}
