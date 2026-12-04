<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Figuras pedagógicas do Tutor Socrático (PedagogicalContext_service::visuals_for).
 *
 * Cada figura que o tutor mostra vem com uma legenda explicativa e uma pergunta orientadora
 * (nunca solta). Três origens, todas relevantes para o conceito em estudo:
 *   exercise  a figura do PRÓPRIO exercício que o aluno errou (reconstruída pelo js/fraction-bars.js)
 *   image     imagens do jogo em assets/img/info_box/ (o aluno reconhece o jogo)
 *   external  imagens de fontes externas (opcional, https) — lista em $config['tutor_external_visuals']
 *
 * Grupos de conceitos (rótulos de knowledge_graph_nodes → grupo).
 */

$config['tutor_concept_groups'] = [
    'Conceito de Fração'      => 'basic',
    'Numerador'               => 'basic',
    'Denominador'             => 'basic',
    'Frações Unitárias'       => 'basic',
    'Frações Próprias'        => 'basic',
    'Adição de Frações'       => 'sum',
    'Subtração de Frações'    => 'sum',
    'Equivalência de Frações' => 'equiv',
    'Comparação de Frações'   => 'equiv',
    'MMC e Denominador Comum' => 'equiv',
    'Frações no Plano'        => 'plane',
    'Frações Mistas'          => 'mixed',
    'Multiplicação de Frações' => 'times',
    'Divisão de Frações'      => 'divide',
    'Frações e Porcentagem'   => 'basic',
];

/** Imagens do jogo por grupo (relativas à raiz do site; só as que existem em assets/img/info_box). */
$config['tutor_game_images'] = [
    'basic'  => ['assets/img/info_box/c1-A-h.png', 'assets/img/info_box/c1-label.png'],
    'sum'    => ['assets/img/info_box/s1-A-h.png', 'assets/img/info_box/s1-B-h.png'],
    'equiv'  => ['assets/img/info_box/s2-A-h.png', 'assets/img/info_box/s2-B-h.png'],
];

/** Imagem do jogo em que o aluno errou (modo a / b), em assets/img/info_box/. */
$config['tutor_game_images_by_game'] = [
    'circleOne' => ['a' => 'assets/img/info_box/c1-A-h.png', 'b' => 'assets/img/info_box/c1-B-h.png'],
    'squareOne' => ['a' => 'assets/img/info_box/s1-A-h.png', 'b' => 'assets/img/info_box/s1-B-h.png'],
    'squareTwo' => ['a' => 'assets/img/info_box/s2-A-h.png', 'b' => 'assets/img/info_box/s2-B-h.png'],
];

/**
 * Fontes externas opcionais (desligadas por padrão). Formato:
 *   ['group' => 'basic', 'src' => 'https://…/figura.png', 'source' => 'Nome da fonte']
 * Só https; a legenda e a pergunta são as do grupo (abaixo).
 */
$config['tutor_external_visuals'] = [];

/** Legenda explicativa + pergunta orientadora por grupo e idioma. */
$config['tutor_visual_texts'] = [
    'basic' => [
        'pt' => ['Cada figura divide um inteiro em partes iguais: o denominador diz em quantas partes, o numerador quantas partes foram pintadas.', 'Quantas partes iguais o inteiro tem, e quantas estão pintadas?'],
        'en' => ['Each figure splits a whole into equal parts: the denominator says how many parts, the numerator how many are painted.', 'How many equal parts does the whole have, and how many are painted?'],
        'es' => ['Cada figura divide un entero en partes iguales: el denominador dice cuántas partes y el numerador cuántas están pintadas.', '¿Cuántas partes iguales tiene el entero y cuántas están pintadas?'],
        'fr' => ['Chaque figure partage un entier en parts égales : le dénominateur dit combien de parts, le numérateur combien sont coloriées.', 'Combien de parts égales l\'entier a-t-il, et combien sont coloriées ?'],
        'it' => ['Ogni figura divide un intero in parti uguali: il denominatore dice quante parti, il numeratore quante sono colorate.', 'Quante parti uguali ha l\'intero e quante sono colorate?'],
    ],
    'sum' => [
        'pt' => ['As barras mostram frações do mesmo inteiro. Para somar ou subtrair, as partes precisam ter o mesmo tamanho.', 'As partes das duas barras têm o mesmo tamanho? O que você faria para poder juntá-las?'],
        'en' => ['The bars show fractions of the same whole. To add or subtract, the parts must be the same size.', 'Are the parts of the two bars the same size? What would you do to put them together?'],
        'es' => ['Las barras muestran fracciones del mismo entero. Para sumar o restar, las partes deben tener el mismo tamaño.', '¿Las partes de las dos barras tienen el mismo tamaño? ¿Qué harías para juntarlas?'],
        'fr' => ['Les barres montrent des fractions du même entier. Pour additionner ou soustraire, les parts doivent avoir la même taille.', 'Les parts des deux barres ont-elles la même taille ? Que ferais-tu pour les réunir ?'],
        'it' => ['Le barre mostrano frazioni dello stesso intero. Per sommare o sottrarre le parti devono avere la stessa dimensione.', 'Le parti delle due barre hanno la stessa dimensione? Cosa faresti per unirle?'],
    ],
    'equiv' => [
        'pt' => ['Duas frações são equivalentes quando cobrem a mesma parte do inteiro, mesmo com partes de tamanhos diferentes.', 'Compare as duas figuras: a parte pintada ocupa o mesmo espaço? O que mudou no número de partes?'],
        'en' => ['Two fractions are equivalent when they cover the same part of the whole, even with parts of different sizes.', 'Compare the two figures: does the painted part take the same space? What changed in the number of parts?'],
        'es' => ['Dos fracciones son equivalentes cuando cubren la misma parte del entero, aunque las partes tengan distinto tamaño.', 'Compara las dos figuras: ¿la parte pintada ocupa el mismo espacio? ¿Qué cambió en el número de partes?'],
        'fr' => ['Deux fractions sont équivalentes quand elles couvrent la même part de l\'entier, même avec des parts de tailles différentes.', 'Compare les deux figures : la partie coloriée occupe-t-elle le même espace ? Qu\'est-ce qui a changé dans le nombre de parts ?'],
        'it' => ['Due frazioni sono equivalenti quando coprono la stessa parte dell\'intero, anche con parti di dimensioni diverse.', 'Confronta le due figure: la parte colorata occupa lo stesso spazio? Cosa è cambiato nel numero di parti?'],
    ],
    'times' => [
        'pt' => ['Multiplicar frações é achar "uma fração de outra fração": o produto é a região onde as duas faixas se cruzam.', 'Quantos quadradinhos tem o inteiro e quantos ficam na região onde as faixas se cruzam?'],
        'en' => ['Multiplying fractions means finding "a fraction of a fraction": the product is the region where the two bands cross.', 'How many small squares does the whole have, and how many are where the bands cross?'],
        'es' => ['Multiplicar fracciones es hallar "una fracción de otra fracción": el producto es la región donde se cruzan las dos franjas.', '¿Cuántos cuadritos tiene el entero y cuántos quedan donde se cruzan las franjas?'],
        'fr' => ['Multiplier des fractions, c\'est trouver "une fraction d\'une fraction" : le produit est la région où les deux bandes se croisent.', 'Combien de petits carrés l\'entier a-t-il, et combien sont dans la région où les bandes se croisent ?'],
        'it' => ['Moltiplicare frazioni significa trovare "una frazione di una frazione": il prodotto è la regione dove le due fasce si incrociano.', 'Quanti quadratini ha l\'intero e quanti stanno nella regione dove le fasce si incrociano?'],
    ],
    'divide' => [
        'pt' => ['Dividir frações pergunta "quantas fatias cabem?" ou reparte a fita em partes iguais.', 'Qual o tamanho de cada fatia, e quantas delas cabem até o fim da fita?'],
        'en' => ['Dividing fractions asks "how many slices fit?" or shares the ribbon into equal parts.', 'How big is each slice, and how many fit up to the end of the ribbon?'],
        'es' => ['Dividir fracciones pregunta "¿cuántas rebanadas caben?" o reparte la cinta en partes iguales.', '¿De qué tamaño es cada rebanada y cuántas caben hasta el final de la cinta?'],
        'fr' => ['Diviser des fractions demande "combien de tranches tiennent ?" ou partage le ruban en parts égales.', 'Quelle est la taille de chaque tranche, et combien tiennent jusqu\'au bout du ruban ?'],
        'it' => ['Dividere frazioni chiede "quante fette entrano?" o divide il nastro in parti uguali.', 'Quanto è grande ogni fetta e quante ne entrano fino alla fine del nastro?'],
    ],
    'plane' => [
        'pt' => ['No plano, cada ponto tem duas coordenadas (x, y); as frações dizem quanto andar em cada eixo.', 'Entre dois números inteiros do eixo, em quantas partes iguais o espaço está dividido? Onde fica o ponto?'],
        'en' => ['On the plane each point has two coordinates (x, y); the fractions say how far to go on each axis.', 'Between two whole numbers on the axis, into how many equal parts is the space divided? Where is the point?'],
        'es' => ['En el plano cada punto tiene dos coordenadas (x, y); las fracciones dicen cuánto avanzar en cada eje.', 'Entre dos enteros del eje, ¿en cuántas partes iguales se divide el espacio? ¿Dónde está el punto?'],
        'fr' => ['Dans le plan, chaque point a deux coordonnées (x, y) ; les fractions disent de combien avancer sur chaque axe.', 'Entre deux entiers de l\'axe, en combien de parts égales l\'espace est-il divisé ? Où est le point ?'],
        'it' => ['Nel piano ogni punto ha due coordinate (x, y); le frazioni dicono quanto avanzare su ogni asse.', 'Tra due interi dell\'asse, in quante parti uguali è diviso lo spazio? Dov\'è il punto?'],
    ],
    'mixed' => [
        'pt' => ['Um número misto junta barras inteiras e uma parte de barra; a fração imprópria conta todas as partes de uma vez.', 'Quantas barras inteiras há, e quantas partes sobram? Quantas partes são ao todo?'],
        'en' => ['A mixed number joins whole bars and part of a bar; the improper fraction counts all the parts at once.', 'How many whole bars are there, and how many parts are left over? How many parts in total?'],
        'es' => ['Un número mixto junta barras enteras y una parte de barra; la fracción impropia cuenta todas las partes a la vez.', '¿Cuántas barras enteras hay y cuántas partes sobran? ¿Cuántas partes son en total?'],
        'fr' => ['Un nombre mixte réunit des barres entières et une partie de barre ; la fraction impropre compte toutes les parts d\'un coup.', 'Combien de barres entières y a-t-il, et combien de parts restent ? Combien de parts en tout ?'],
        'it' => ['Un numero misto unisce barre intere e una parte di barra; la frazione impropria conta tutte le parti insieme.', 'Quante barre intere ci sono e quante parti avanzano? Quante parti in tutto?'],
    ],
];

/**
 * Figuras de CONCEITO (estilo do livro de frações: partes iguais, barras, círculos, faixas, fita, plano),
 * com números de exemplo diferentes dos do exercício; variam a cada visita. Desenhadas por js/tutor-figures.js.
 */
$config['tutor_concept_examples'] = [
    'basic'  => [
        ['type' => 'parts', 'shape' => 'circle', 'den' => 4, 'num' => 3],
        ['type' => 'parts', 'shape' => 'bar', 'den' => 6, 'num' => 2],
        ['type' => 'parts', 'shape' => 'circle', 'den' => 8, 'num' => 5],
        ['type' => 'parts', 'shape' => 'bar', 'den' => 3, 'num' => 1],
    ],
    'sum'    => [
        ['type' => 'sum', 'a' => ['n' => 1, 'd' => 2], 'b' => ['n' => 1, 'd' => 4]],
        ['type' => 'sum', 'a' => ['n' => 1, 'd' => 3], 'b' => ['n' => 1, 'd' => 6]],
        ['type' => 'sum', 'a' => ['n' => 3, 'd' => 4], 'b' => ['n' => 1, 'd' => 8]],
    ],
    'equiv'  => [
        ['type' => 'equiv', 'a' => ['n' => 1, 'd' => 2], 'b' => ['n' => 2, 'd' => 4]],
        ['type' => 'equiv', 'a' => ['n' => 1, 'd' => 3], 'b' => ['n' => 2, 'd' => 6]],
        ['type' => 'equiv', 'a' => ['n' => 3, 'd' => 4], 'b' => ['n' => 6, 'd' => 8]],
    ],
    'times'  => [
        ['type' => 'area', 'a' => ['n' => 2, 'd' => 3], 'c' => ['n' => 1, 'd' => 2]],
        ['type' => 'area', 'a' => ['n' => 3, 'd' => 4], 'c' => ['n' => 2, 'd' => 3]],
        ['type' => 'area', 'a' => ['n' => 1, 'd' => 3], 'c' => ['n' => 3, 'd' => 4]],
    ],
    'divide' => [
        ['type' => 'ribbon', 'a' => ['n' => 3, 'd' => 4], 'c' => ['n' => 1, 'd' => 4]],
        ['type' => 'ribbon', 'a' => ['n' => 2, 'd' => 3], 'c' => ['n' => 1, 'd' => 6]],
        ['type' => 'ribbon', 'a' => ['n' => 1, 'd' => 2], 'c' => ['n' => 1, 'd' => 8]],
    ],
    'plane'  => [
        ['type' => 'plane', 'den' => 2, 'x' => 3, 'y' => 1],
        ['type' => 'plane', 'den' => 4, 'x' => 5, 'y' => 2],
        ['type' => 'plane', 'den' => 3, 'x' => 4, 'y' => 5],
    ],
    'mixed'  => [
        ['type' => 'mixed', 'n' => 7, 'd' => 4],
        ['type' => 'mixed', 'n' => 5, 'd' => 3],
        ['type' => 'mixed', 'n' => 9, 'd' => 4],
    ],
];

/** Legenda + pergunta da figura do EXERCÍCIO que o aluno errou (sem a resposta). */
$config['tutor_exercise_texts'] = [
    'pt' => ['Esta é a figura do exercício em que você errou: observe o que o jogo mostrou, sem pressa.', 'O que você vê na figura? Descreva com as suas palavras o que cada parte representa.'],
    'en' => ['This is the figure of the exercise you got wrong: take your time and look at what the game showed.', 'What do you see in the figure? Describe in your own words what each part stands for.'],
    'es' => ['Esta es la figura del ejercicio en el que te equivocaste: observa con calma lo que mostró el juego.', '¿Qué ves en la figura? Describe con tus palabras qué representa cada parte.'],
    'fr' => ['Voici la figure de l\'exercice où tu t\'es trompé : observe sans te presser ce que le jeu a montré.', 'Que vois-tu sur la figure ? Décris avec tes mots ce que représente chaque partie.'],
    'it' => ['Questa è la figura dell\'esercizio in cui hai sbagliato: osserva con calma ciò che ha mostrato il gioco.', 'Cosa vedi nella figura? Descrivi con parole tue cosa rappresenta ogni parte.'],
];