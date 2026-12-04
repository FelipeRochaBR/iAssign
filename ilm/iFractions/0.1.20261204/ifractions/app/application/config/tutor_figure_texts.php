<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Descrição pedagógica PRÓPRIA de cada figura do Tutor IA: [explicação, pergunta orientadora], por idioma.
 * Os marcadores {x} são trocados pelos valores da figura (PedagogicalContext_service::figure_texts), então o
 * texto descreve exatamente o que o aluno vê. As figuras do EXERCÍCIO errado só descrevem o que o jogo mostrou:
 * nunca trazem o resultado. O botão «Modo voz» de cada figura lê a explicação e a pergunta em voz alta.
 *
 * Chaves: concept_<tipo> (parts, sum, equiv, area, ribbon, plane, mixed) · exercise_<tipo> (…_a / _b por modo)
 *         · image_<jogo> · image_generic
 */

$config['tutor_figure_texts'] = [

    // ── Figuras de conceito (números de exemplo; podem ser explicados por inteiro) ──────────────
    'concept_parts' => [
        'pt' => ['A figura mostra um inteiro dividido em {den} partes iguais, com {num} partes pintadas. Por isso a fração pintada é {num}/{den}: o denominador {den} conta as partes iguais do inteiro e o numerador {num} conta as partes pintadas.', 'Se pintássemos mais uma parte, que fração ficaria pintada?'],
        'en' => ['The figure shows a whole split into {den} equal parts, with {num} parts painted. So the painted fraction is {num}/{den}: the denominator {den} counts the equal parts of the whole and the numerator {num} counts the painted parts.', 'If we painted one more part, what fraction would be painted?'],
        'es' => ['La figura muestra un entero dividido en {den} partes iguales, con {num} partes pintadas. Por eso la fracción pintada es {num}/{den}: el denominador {den} cuenta las partes iguales del entero y el numerador {num} cuenta las partes pintadas.', 'Si pintáramos una parte más, ¿qué fracción quedaría pintada?'],
        'fr' => ['La figure montre un entier partagé en {den} parts égales, dont {num} sont coloriées. La fraction coloriée est donc {num}/{den} : le dénominateur {den} compte les parts égales de l\'entier et le numérateur {num} compte les parts coloriées.', 'Si on coloriait une part de plus, quelle fraction serait coloriée ?'],
        'it' => ['La figura mostra un intero diviso in {den} parti uguali, con {num} parti colorate. Quindi la frazione colorata è {num}/{den}: il denominatore {den} conta le parti uguali dell\'intero e il numeratore {num} conta le parti colorate.', 'Se colorassimo una parte in più, quale frazione sarebbe colorata?'],
    ],
    'concept_sum' => [
        'pt' => ['As duas primeiras barras mostram {a} e {b} do mesmo inteiro, mas as partes têm tamanhos diferentes e por isso ainda não dá para somar. A barra de baixo está dividida em {common} partes iguais: esse é o tamanho de parte que serve para as duas frações.', 'Quantas partes pequenas da barra de baixo cabem em {a} e quantas cabem em {b}?'],
        'en' => ['The first two bars show {a} and {b} of the same whole, but the parts have different sizes, so we cannot add yet. The bottom bar is split into {common} equal parts: that part size works for both fractions.', 'How many small parts of the bottom bar fit in {a}, and how many fit in {b}?'],
        'es' => ['Las dos primeras barras muestran {a} y {b} del mismo entero, pero las partes tienen tamaños distintos y por eso aún no se puede sumar. La barra de abajo está dividida en {common} partes iguales: ese tamaño de parte sirve para las dos fracciones.', '¿Cuántas partes pequeñas de la barra de abajo caben en {a} y cuántas en {b}?'],
        'fr' => ['Les deux premières barres montrent {a} et {b} du même entier, mais les parts ont des tailles différentes : on ne peut pas encore additionner. La barre du bas est partagée en {common} parts égales : cette taille de part convient aux deux fractions.', 'Combien de petites parts de la barre du bas tiennent dans {a}, et combien dans {b} ?'],
        'it' => ['Le prime due barre mostrano {a} e {b} dello stesso intero, ma le parti hanno dimensioni diverse e quindi non si può ancora sommare. La barra in basso è divisa in {common} parti uguali: questa dimensione va bene per entrambe le frazioni.', 'Quante piccole parti della barra in basso entrano in {a} e quante in {b}?'],
    ],
    'concept_equiv' => [
        'pt' => ['As duas barras têm o mesmo comprimento. A parte pintada de {a} termina no mesmo ponto da parte pintada de {b}, marcado pela linha tracejada. Elas cobrem a mesma parte do inteiro com partes de tamanhos diferentes: por isso são frações equivalentes.', 'O que mudou no número de partes de uma barra para a outra, e o que aconteceu com o número de partes pintadas?'],
        'en' => ['The two bars have the same length. The painted part of {a} ends at the same point as the painted part of {b}, marked by the dashed line. They cover the same part of the whole with parts of different sizes: that is why they are equivalent fractions.', 'What changed in the number of parts from one bar to the other, and what happened to the number of painted parts?'],
        'es' => ['Las dos barras tienen la misma longitud. La parte pintada de {a} termina en el mismo punto que la de {b}, marcado por la línea discontinua. Cubren la misma parte del entero con partes de tamaños distintos: por eso son fracciones equivalentes.', '¿Qué cambió en el número de partes de una barra a la otra y qué pasó con el número de partes pintadas?'],
        'fr' => ['Les deux barres ont la même longueur. La partie coloriée de {a} se termine au même point que celle de {b}, marqué par la ligne pointillée. Elles couvrent la même part de l\'entier avec des parts de tailles différentes : ce sont des fractions équivalentes.', 'Qu\'est-ce qui a changé dans le nombre de parts d\'une barre à l\'autre, et que s\'est-il passé pour le nombre de parts coloriées ?'],
        'it' => ['Le due barre hanno la stessa lunghezza. La parte colorata di {a} finisce nello stesso punto di quella di {b}, indicato dalla linea tratteggiata. Coprono la stessa parte dell\'intero con parti di dimensioni diverse: per questo sono frazioni equivalenti.', 'Cosa è cambiato nel numero di parti da una barra all\'altra e cosa è successo al numero di parti colorate?'],
    ],
    'concept_area' => [
        'pt' => ['O quadrado é o inteiro e está dividido em {total} quadradinhos iguais. As colunas azuis ocupam {a} do inteiro e as linhas verdes ocupam {c}. A região laranja, onde as duas faixas se cruzam, mostra a multiplicação: é "{c} de {a}".', 'Quantos quadradinhos tem a região laranja e que fração dos {total} quadradinhos do inteiro eles representam?'],
        'en' => ['The square is the whole, split into {total} equal small squares. The blue columns take up {a} of the whole and the green rows take up {c}. The orange region, where the two bands cross, shows the multiplication: it is "{c} of {a}".', 'How many small squares does the orange region have, and what fraction of the {total} small squares of the whole do they make?'],
        'es' => ['El cuadrado es el entero y está dividido en {total} cuadritos iguales. Las columnas azules ocupan {a} del entero y las filas verdes ocupan {c}. La región naranja, donde se cruzan las dos franjas, muestra la multiplicación: es "{c} de {a}".', '¿Cuántos cuadritos tiene la región naranja y qué fracción de los {total} cuadritos del entero representan?'],
        'fr' => ['Le carré est l\'entier, partagé en {total} petits carrés égaux. Les colonnes bleues occupent {a} de l\'entier et les lignes vertes occupent {c}. La région orange, où les deux bandes se croisent, montre la multiplication : c\'est "{c} de {a}".', 'Combien de petits carrés la région orange a-t-elle, et quelle fraction des {total} petits carrés de l\'entier représentent-ils ?'],
        'it' => ['Il quadrato è l\'intero, diviso in {total} quadratini uguali. Le colonne blu occupano {a} dell\'intero e le righe verdi occupano {c}. La regione arancione, dove le due fasce si incrociano, mostra la moltiplicazione: è "{c} di {a}".', 'Quanti quadratini ha la regione arancione e quale frazione dei {total} quadratini dell\'intero rappresentano?'],
    ],
    'concept_ribbon' => [
        'pt' => ['A fita azul mede {a} do inteiro. A fita verde mostra fatias de tamanho {c}, uma depois da outra. A linha vermelha marca onde a fita azul termina. Dividir {a} por {c} é perguntar quantas fatias de {c} cabem na fita azul.', 'Quantas fatias verdes cabem até a linha vermelha?'],
        'en' => ['The blue ribbon measures {a} of the whole. The green ribbon shows slices of size {c}, one after the other. The red line marks where the blue ribbon ends. Dividing {a} by {c} means asking how many slices of {c} fit in the blue ribbon.', 'How many green slices fit up to the red line?'],
        'es' => ['La cinta azul mide {a} del entero. La cinta verde muestra rebanadas de tamaño {c}, una tras otra. La línea roja marca dónde termina la cinta azul. Dividir {a} entre {c} es preguntar cuántas rebanadas de {c} caben en la cinta azul.', '¿Cuántas rebanadas verdes caben hasta la línea roja?'],
        'fr' => ['Le ruban bleu mesure {a} de l\'entier. Le ruban vert montre des tranches de taille {c}, l\'une après l\'autre. La ligne rouge marque la fin du ruban bleu. Diviser {a} par {c}, c\'est demander combien de tranches de {c} tiennent dans le ruban bleu.', 'Combien de tranches vertes tiennent jusqu\'à la ligne rouge ?'],
        'it' => ['Il nastro blu misura {a} dell\'intero. Il nastro verde mostra fette di dimensione {c}, una dopo l\'altra. La linea rossa segna dove finisce il nastro blu. Dividere {a} per {c} significa chiedere quante fette di {c} entrano nel nastro blu.', 'Quante fette verdi entrano fino alla linea rossa?'],
    ],
    'concept_plane' => [
        'pt' => ['No plano, cada ponto tem duas coordenadas (x, y). Cada unidade dos eixos está dividida em {den} partes iguais. O ponto vermelho está a {xs} na horizontal (eixo x) e a {ys} na vertical (eixo y); as linhas tracejadas mostram o caminho até os eixos.', 'Quantas partes você andou na horizontal e quantas na vertical para chegar ao ponto?'],
        'en' => ['On the plane, each point has two coordinates (x, y). Each unit on the axes is split into {den} equal parts. The red point is at {xs} horizontally (x axis) and {ys} vertically (y axis); the dashed lines show the path to the axes.', 'How many parts did you move horizontally and how many vertically to reach the point?'],
        'es' => ['En el plano, cada punto tiene dos coordenadas (x, y). Cada unidad de los ejes está dividida en {den} partes iguales. El punto rojo está a {xs} en horizontal (eje x) y a {ys} en vertical (eje y); las líneas discontinuas muestran el camino hasta los ejes.', '¿Cuántas partes avanzaste en horizontal y cuántas en vertical para llegar al punto?'],
        'fr' => ['Dans le plan, chaque point a deux coordonnées (x, y). Chaque unité des axes est partagée en {den} parts égales. Le point rouge est à {xs} à l\'horizontale (axe x) et à {ys} à la verticale (axe y) ; les pointillés montrent le chemin jusqu\'aux axes.', 'Combien de parts as-tu avancé à l\'horizontale et combien à la verticale pour atteindre le point ?'],
        'it' => ['Nel piano ogni punto ha due coordinate (x, y). Ogni unità degli assi è divisa in {den} parti uguali. Il punto rosso è a {xs} in orizzontale (asse x) e a {ys} in verticale (asse y); le linee tratteggiate mostrano il percorso fino agli assi.', 'Quante parti hai percorso in orizzontale e quante in verticale per arrivare al punto?'],
    ],
    'concept_mixed' => [
        'pt' => ['A figura tem {n} partes de tamanho 1/{d}, juntadas em barras inteiras de {d} partes. Cada barra totalmente pintada vale 1 inteiro e a barra incompleta guarda o resto. Assim {n}/{d} também se escreve como {whole} inteiros e {rest}/{d}.', 'Quantas barras inteiras estão cheias e quantas partes sobram na última barra?'],
        'en' => ['The figure has {n} parts of size 1/{d}, grouped into whole bars of {d} parts. Each fully painted bar is worth 1 whole and the incomplete bar holds the rest. So {n}/{d} can also be written as {whole} wholes and {rest}/{d}.', 'How many whole bars are full, and how many parts are left in the last bar?'],
        'es' => ['La figura tiene {n} partes de tamaño 1/{d}, agrupadas en barras enteras de {d} partes. Cada barra totalmente pintada vale 1 entero y la barra incompleta guarda el resto. Así {n}/{d} también se escribe como {whole} enteros y {rest}/{d}.', '¿Cuántas barras enteras están llenas y cuántas partes sobran en la última barra?'],
        'fr' => ['La figure a {n} parts de taille 1/{d}, regroupées en barres entières de {d} parts. Chaque barre entièrement coloriée vaut 1 entier et la barre incomplète garde le reste. Ainsi {n}/{d} s\'écrit aussi {whole} entiers et {rest}/{d}.', 'Combien de barres entières sont pleines, et combien de parts restent dans la dernière barre ?'],
        'it' => ['La figura ha {n} parti di dimensione 1/{d}, raggruppate in barre intere da {d} parti. Ogni barra tutta colorata vale 1 intero e la barra incompleta contiene il resto. Così {n}/{d} si scrive anche {whole} interi e {rest}/{d}.', 'Quante barre intere sono piene e quante parti avanzano nell\'ultima barra?'],
    ],

    // ── Figuras do EXERCÍCIO errado (só o que o jogo mostrou; nunca o resultado) ──────────────
    'exercise_fraction_product' => [
        'pt' => ['Esta é a figura do seu exercício. O quadrado é o inteiro; as colunas azuis mostram {a} e as linhas verdes mostram {b}. O que você precisa descobrir fica na região onde as duas faixas se cruzam.', 'Quantos quadradinhos tem o inteiro? E quantos você acha que ficam na região onde as faixas se cruzam?'],
        'en' => ['This is the figure of your exercise. The square is the whole; the blue columns show {a} and the green rows show {b}. What you need to find is in the region where the two bands cross.', 'How many small squares does the whole have? And how many do you think are in the region where the bands cross?'],
        'es' => ['Esta es la figura de tu ejercicio. El cuadrado es el entero; las columnas azules muestran {a} y las filas verdes muestran {b}. Lo que debes descubrir está en la región donde se cruzan las dos franjas.', '¿Cuántos cuadritos tiene el entero? ¿Y cuántos crees que quedan en la región donde se cruzan las franjas?'],
        'fr' => ['Voici la figure de ton exercice. Le carré est l\'entier ; les colonnes bleues montrent {a} et les lignes vertes montrent {b}. Ce que tu dois trouver se situe dans la région où les deux bandes se croisent.', 'Combien de petits carrés l\'entier a-t-il ? Et combien penses-tu qu\'il y en a dans la région où les bandes se croisent ?'],
        'it' => ['Questa è la figura del tuo esercizio. Il quadrato è l\'intero; le colonne blu mostrano {a} e le righe verdi mostrano {b}. Ciò che devi scoprire è nella regione dove le due fasce si incrociano.', 'Quanti quadratini ha l\'intero? E quanti pensi che siano nella regione dove le fasce si incrociano?'],
    ],
    'exercise_fraction_division_a' => [
        'pt' => ['Esta é a figura do seu exercício. A fita azul mede {a} e as fatias verdes têm tamanho {c}, uma depois da outra. A linha vermelha marca o fim da fita azul.', 'Quantas fatias de {c} você acha que cabem até a linha vermelha?'],
        'en' => ['This is the figure of your exercise. The blue ribbon measures {a} and the green slices have size {c}, one after the other. The red line marks the end of the blue ribbon.', 'How many slices of {c} do you think fit up to the red line?'],
        'es' => ['Esta es la figura de tu ejercicio. La cinta azul mide {a} y las rebanadas verdes tienen tamaño {c}, una tras otra. La línea roja marca el final de la cinta azul.', '¿Cuántas rebanadas de {c} crees que caben hasta la línea roja?'],
        'fr' => ['Voici la figure de ton exercice. Le ruban bleu mesure {a} et les tranches vertes ont la taille {c}, l\'une après l\'autre. La ligne rouge marque la fin du ruban bleu.', 'Combien de tranches de {c} penses-tu qu\'il y a jusqu\'à la ligne rouge ?'],
        'it' => ['Questa è la figura del tuo esercizio. Il nastro blu misura {a} e le fette verdi hanno dimensione {c}, una dopo l\'altra. La linea rossa segna la fine del nastro blu.', 'Quante fette di {c} pensi che entrino fino alla linea rossa?'],
    ],
    'exercise_fraction_division_b' => [
        'pt' => ['Esta é a figura do seu exercício. A fita azul mede {a} e precisa ser repartida em {n} grupos iguais.', 'Em quantas partes pequenas a fita está cortada e quantas partes ficam em cada grupo?'],
        'en' => ['This is the figure of your exercise. The blue ribbon measures {a} and must be shared into {n} equal groups.', 'Into how many small parts is the ribbon cut, and how many parts go in each group?'],
        'es' => ['Esta es la figura de tu ejercicio. La cinta azul mide {a} y debe repartirse en {n} grupos iguales.', '¿En cuántas partes pequeñas está cortada la cinta y cuántas partes quedan en cada grupo?'],
        'fr' => ['Voici la figure de ton exercice. Le ruban bleu mesure {a} et doit être partagé en {n} groupes égaux.', 'En combien de petites parts le ruban est-il coupé, et combien de parts y a-t-il dans chaque groupe ?'],
        'it' => ['Questa è la figura del tuo esercizio. Il nastro blu misura {a} e va diviso in {n} gruppi uguali.', 'In quante piccole parti è tagliato il nastro e quante parti ci sono in ogni gruppo?'],
    ],
    'exercise_coordinate_plane_a' => [
        'pt' => ['Esta é a figura do seu exercício. O ponto vermelho é onde você marcou no mapa; cada unidade dos eixos está dividida em {den} partes iguais. O jogo pedia o ponto ({xt}, {yt}).', 'O ponto vermelho está onde você queria? Quantas partes andou na horizontal e quantas na vertical?'],
        'en' => ['This is the figure of your exercise. The red point is where you marked on the map; each unit on the axes is split into {den} equal parts. The game asked for the point ({xt}, {yt}).', 'Is the red point where you wanted it? How many parts did you move horizontally and how many vertically?'],
        'es' => ['Esta es la figura de tu ejercicio. El punto rojo es donde marcaste en el mapa; cada unidad de los ejes está dividida en {den} partes iguales. El juego pedía el punto ({xt}, {yt}).', '¿El punto rojo está donde querías? ¿Cuántas partes avanzaste en horizontal y cuántas en vertical?'],
        'fr' => ['Voici la figure de ton exercice. Le point rouge est l\'endroit où tu as marqué sur la carte ; chaque unité des axes est partagée en {den} parts égales. Le jeu demandait le point ({xt}, {yt}).', 'Le point rouge est-il là où tu voulais ? Combien de parts as-tu avancé à l\'horizontale et à la verticale ?'],
        'it' => ['Questa è la figura del tuo esercizio. Il punto rosso è dove hai segnato sulla mappa; ogni unità degli assi è divisa in {den} parti uguali. Il gioco chiedeva il punto ({xt}, {yt}).', 'Il punto rosso è dove volevi? Quante parti hai percorso in orizzontale e quante in verticale?'],
    ],
    'exercise_coordinate_plane_b' => [
        'pt' => ['Esta é a figura do seu exercício. O ponto vermelho é o tesouro no mapa; cada unidade dos eixos está dividida em {den} partes iguais. O jogo pedia que você dissesse as coordenadas dele.', 'Em que ponto do eixo x e em que ponto do eixo y o tesouro se encontra? Conte as partes.'],
        'en' => ['This is the figure of your exercise. The red point is the treasure on the map; each unit on the axes is split into {den} equal parts. The game asked you to say its coordinates.', 'At what point of the x axis and of the y axis is the treasure? Count the parts.'],
        'es' => ['Esta es la figura de tu ejercicio. El punto rojo es el tesoro en el mapa; cada unidad de los ejes está dividida en {den} partes iguales. El juego pedía que dijeras sus coordenadas.', '¿En qué punto del eje x y del eje y está el tesoro? Cuenta las partes.'],
        'fr' => ['Voici la figure de ton exercice. Le point rouge est le trésor sur la carte ; chaque unité des axes est partagée en {den} parts égales. Le jeu te demandait ses coordonnées.', 'À quel point de l\'axe x et de l\'axe y se trouve le trésor ? Compte les parts.'],
        'it' => ['Questa è la figura del tuo esercizio. Il punto rosso è il tesoro sulla mappa; ogni unità degli assi è divisa in {den} parti uguali. Il gioco chiedeva di dire le sue coordinate.', 'In quale punto dell\'asse x e dell\'asse y si trova il tesoro? Conta le parti.'],
    ],
    'exercise_mixed_conversion' => [
        'pt' => ['Esta é a figura do seu exercício: {n} partes de tamanho 1/{d}, juntadas em barras de {d} partes. É a quantidade que o jogo pediu para converter entre fração imprópria e número misto.', 'Quantas barras inteiras dá para encher e quantas partes sobram na última?'],
        'en' => ['This is the figure of your exercise: {n} parts of size 1/{d}, grouped into bars of {d} parts. It is the amount the game asked you to convert between an improper fraction and a mixed number.', 'How many whole bars can be filled and how many parts are left in the last one?'],
        'es' => ['Esta es la figura de tu ejercicio: {n} partes de tamaño 1/{d}, agrupadas en barras de {d} partes. Es la cantidad que el juego pidió convertir entre fracción impropia y número mixto.', '¿Cuántas barras enteras se pueden llenar y cuántas partes sobran en la última?'],
        'fr' => ['Voici la figure de ton exercice : {n} parts de taille 1/{d}, regroupées en barres de {d} parts. C\'est la quantité que le jeu demandait de convertir entre fraction impropre et nombre mixte.', 'Combien de barres entières peut-on remplir et combien de parts restent dans la dernière ?'],
        'it' => ['Questa è la figura del tuo esercizio: {n} parti di dimensione 1/{d}, raggruppate in barre da {d} parti. È la quantità che il gioco chiedeva di convertire tra frazione impropria e numero misto.', 'Quante barre intere si possono riempire e quante parti avanzano nell\'ultima?'],
    ],
    'exercise_bars_sum' => [
        'pt' => ['Esta é a figura do seu exercício. Cada barra mostra uma fração unitária do mesmo inteiro ({dens}); as partes de cada barra têm tamanhos diferentes.', 'As partes das barras têm o mesmo tamanho? O que você pode fazer para poder juntá-las?'],
        'en' => ['This is the figure of your exercise. Each bar shows a unit fraction of the same whole ({dens}); the parts of each bar have different sizes.', 'Do the parts of the bars have the same size? What can you do to put them together?'],
        'es' => ['Esta es la figura de tu ejercicio. Cada barra muestra una fracción unitaria del mismo entero ({dens}); las partes de cada barra tienen tamaños distintos.', '¿Las partes de las barras tienen el mismo tamaño? ¿Qué puedes hacer para juntarlas?'],
        'fr' => ['Voici la figure de ton exercice. Chaque barre montre une fraction unitaire du même entier ({dens}) ; les parts de chaque barre ont des tailles différentes.', 'Les parts des barres ont-elles la même taille ? Que peux-tu faire pour les réunir ?'],
        'it' => ['Questa è la figura del tuo esercizio. Ogni barra mostra una frazione unitaria dello stesso intero ({dens}); le parti di ogni barra hanno dimensioni diverse.', 'Le parti delle barre hanno la stessa dimensione? Cosa puoi fare per unirle?'],
    ],
    'exercise_bars_equivalence' => [
        'pt' => ['Esta é a figura do seu exercício: duas barras do mesmo comprimento, uma com {a} e outra com {b} do inteiro pintados.', 'As duas partes pintadas ocupam o mesmo espaço? Por que isso acontece?'],
        'en' => ['This is the figure of your exercise: two bars of the same length, one with {a} and the other with {b} of the whole painted.', 'Do the two painted parts take the same space? Why does that happen?'],
        'es' => ['Esta es la figura de tu ejercicio: dos barras de la misma longitud, una con {a} y otra con {b} del entero pintados.', '¿Las dos partes pintadas ocupan el mismo espacio? ¿Por qué sucede eso?'],
        'fr' => ['Voici la figure de ton exercice : deux barres de même longueur, l\'une avec {a} et l\'autre avec {b} de l\'entier coloriés.', 'Les deux parties coloriées occupent-elles le même espace ? Pourquoi ?'],
        'it' => ['Questa è la figura del tuo esercizio: due barre della stessa lunghezza, una con {a} e l\'altra con {b} dell\'intero colorati.', 'Le due parti colorate occupano lo stesso spazio? Perché succede?'],
    ],

    // ── Imagens do jogo ────────────────────────────────────────────────────────────────────────
    'image_circleOne' => [
        'pt' => ['Imagem do jogo da pipa: o menino anda pelo caminho e cada círculo ou arco mostra uma parte do inteiro que ele percorre. Somar ou subtrair frações é andar mais ou menos desses arcos.', 'Que fração de um círculo cada arco representa, e quantos arcos o menino precisa andar até a pipa?'],
        'en' => ['Image of the kite game: the boy walks along the path and each circle or arc shows a part of the whole he covers. Adding or subtracting fractions means walking more or fewer of these arcs.', 'What fraction of a circle does each arc stand for, and how many arcs does the boy need to walk to reach the kite?'],
        'es' => ['Imagen del juego de la cometa: el niño camina por el camino y cada círculo o arco muestra una parte del entero que recorre. Sumar o restar fracciones es caminar más o menos de esos arcos.', '¿Qué fracción de un círculo representa cada arco y cuántos arcos necesita caminar el niño hasta la cometa?'],
        'fr' => ['Image du jeu du cerf-volant : le garçon avance sur le chemin et chaque cercle ou arc montre une partie de l\'entier qu\'il parcourt. Additionner ou soustraire des fractions, c\'est avancer de plus ou moins de ces arcs.', 'Quelle fraction de cercle chaque arc représente-t-il, et combien d\'arcs le garçon doit-il parcourir jusqu\'au cerf-volant ?'],
        'it' => ['Immagine del gioco dell\'aquilone: il bambino cammina lungo il percorso e ogni cerchio o arco mostra una parte dell\'intero che percorre. Sommare o sottrarre frazioni significa percorrere più o meno di questi archi.', 'Che frazione di cerchio rappresenta ogni arco e quanti archi deve percorrere il bambino fino all\'aquilone?'],
    ],
    'image_squareOne' => [
        'pt' => ['Imagem do jogo do trator: os blocos que o trator leva representam frações do mesmo inteiro e o buraco no chão mostra o espaço que eles devem preencher. Somar é o trator indo para a direita; subtrair é ir para a esquerda.', 'Os blocos do trator preenchem o buraco por inteiro? Quanto falta ou sobra?'],
        'en' => ['Image of the tractor game: the blocks the tractor carries stand for fractions of the same whole and the hole in the ground shows the space they must fill. Adding is the tractor going right; subtracting is going left.', 'Do the tractor\'s blocks fill the hole completely? How much is missing or left over?'],
        'es' => ['Imagen del juego del tractor: los bloques que lleva el tractor representan fracciones del mismo entero y el agujero en el suelo muestra el espacio que deben llenar. Sumar es el tractor yendo a la derecha; restar es ir a la izquierda.', '¿Los bloques del tractor llenan el agujero por completo? ¿Cuánto falta o sobra?'],
        'fr' => ['Image du jeu du tracteur : les blocs que le tracteur transporte représentent des fractions du même entier et le trou dans le sol montre l\'espace à remplir. Additionner, c\'est aller vers la droite ; soustraire, c\'est aller vers la gauche.', 'Les blocs du tracteur remplissent-ils entièrement le trou ? Combien manque-t-il ou en reste-t-il ?'],
        'it' => ['Immagine del gioco del trattore: i blocchi che il trattore porta rappresentano frazioni dello stesso intero e la buca nel terreno mostra lo spazio da riempire. Sommare è andare a destra; sottrarre è andare a sinistra.', 'I blocchi del trattore riempiono completamente la buca? Quanto manca o avanza?'],
    ],
    'image_squareTwo' => [
        'pt' => ['Imagem do jogo dos retângulos: dois retângulos do mesmo tamanho são divididos em quantidades de partes diferentes. Frações equivalentes pintam a mesma área, mesmo com partes de tamanhos diferentes.', 'As duas partes pintadas ocupam a mesma área? O que mudou no número de partes de um retângulo para o outro?'],
        'en' => ['Image of the rectangles game: two rectangles of the same size are split into different numbers of parts. Equivalent fractions paint the same area, even with parts of different sizes.', 'Do the two painted parts cover the same area? What changed in the number of parts from one rectangle to the other?'],
        'es' => ['Imagen del juego de los rectángulos: dos rectángulos del mismo tamaño se dividen en cantidades de partes distintas. Las fracciones equivalentes pintan la misma área, aunque las partes tengan tamaños distintos.', '¿Las dos partes pintadas cubren la misma área? ¿Qué cambió en el número de partes de un rectángulo al otro?'],
        'fr' => ['Image du jeu des rectangles : deux rectangles de même taille sont partagés en nombres de parts différents. Les fractions équivalentes colorient la même aire, même avec des parts de tailles différentes.', 'Les deux parties coloriées couvrent-elles la même aire ? Qu\'est-ce qui a changé dans le nombre de parts d\'un rectangle à l\'autre ?'],
        'it' => ['Immagine del gioco dei rettangoli: due rettangoli della stessa dimensione sono divisi in numeri diversi di parti. Le frazioni equivalenti colorano la stessa area, anche con parti di dimensioni diverse.', 'Le due parti colorate coprono la stessa area? Cosa è cambiato nel numero di parti da un rettangolo all\'altro?'],
    ],
    'image_generic' => [
        'pt' => ['Imagem do jogo que você jogou: ela mostra a situação em que o exercício aparece, com as frações representadas por partes de um inteiro.', 'O que você vê nesta imagem que ajuda a entender o seu exercício?'],
        'en' => ['Image of the game you played: it shows the situation where the exercise appears, with fractions shown as parts of a whole.', 'What do you see in this image that helps you understand your exercise?'],
        'es' => ['Imagen del juego que jugaste: muestra la situación en la que aparece el ejercicio, con las fracciones representadas como partes de un entero.', '¿Qué ves en esta imagen que te ayude a entender tu ejercicio?'],
        'fr' => ['Image du jeu auquel tu as joué : elle montre la situation où apparaît l\'exercice, avec les fractions représentées par des parts d\'un entier.', 'Que vois-tu dans cette image qui t\'aide à comprendre ton exercice ?'],
        'it' => ['Immagine del gioco che hai giocato: mostra la situazione in cui compare l\'esercizio, con le frazioni rappresentate come parti di un intero.', 'Cosa vedi in questa immagine che ti aiuta a capire il tuo esercizio?'],
    ],
];
