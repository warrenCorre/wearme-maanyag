<?php

namespace App\Services\Assistant;

use Carbon\CarbonImmutable;

/**
 * Understands everyday store questions in English, Cebuano and Taglish without a provider call.
 *
 * The rule that keeps this safe: every word of the turn must be recognized. Any word left over
 * (an unknown filter, name, date or detail) means the turn is not understood here and goes to
 * the normal Gemini flow, so a filter is never silently dropped.
 */
class AssistantQuickIntentParser
{
    /** Periods in matching order; each phrase is removed from the turn once it is recognized. */
    private const PERIODS = [
        'last_30_days' => '(?:in |for |over )?(?:the )?(?:last|past) (?:30|thirty) days|(?:nitong |these |the )?(?:past few weeks|recent weeks)|lately|recently|these days',
        'last_7_days' => '(?:in |for |over )?(?:the )?(?:last|past) (?:7|seven) days|(?:the )?past week',
        'last_week' => '(?:last|previous|prior) (?:na )?(?:week|wk|linggo|semana)|(?:kaniadtong |sa )?(?:miaging|niaging|nilabay nga) semana(?:ha)?|(?:noong |sa )?nakaraang linggo',
        'this_week' => '(?:this|current) (?:week|wk)|the week|(?:karong|karon nga|ning) semana(?:ha)?|(?:ngayong|ngayon) (?:linggo|week)|this linggo',
        'last_month' => '(?:last|previous|prior) (?:na )?(?:month|buwan|bulan)|(?:kaniadtong |sa )?(?:miaging|niaging|nilabay nga) bulan(?:a)?|(?:noong |sa )?nakaraang buwan',
        'this_month' => '(?:this|current) (?:month|buwan)|the month|month to date|(?:karong|karon nga|ning) bulan(?:a)?|(?:ngayong|ngayon) (?:buwan|month)',
        'last_year' => '(?:last|previous|prior) (?:year|taon)|(?:kaniadtong |sa )?(?:miaging|niaging) tuig(?:a)?|(?:noong |sa )?nakaraang taon',
        'this_year' => '(?:this|current) (?:year|taon)|year to date|(?:karong|karon nga|ning) tuig(?:a)?|(?:ngayong|ngayon) (?:taon|year)',
        'yesterday' => 'yesterday|kahapon|(?:ka)?gahapon',
        'today' => 'today|tonight|(?:karong|karon nga|karon|ron) adlaw(?:a)?|(?:ngayong|ngayon) araw',
        'all_time' => '(?:of )?all time|since we (?:started|opened)|ever since|ever',
    ];

    private const MONTHS = [
        'january' => 1, 'enero' => 1, 'jan' => 1, 'february' => 2, 'pebrero' => 2, 'feb' => 2, 'march' => 3, 'marso' => 3, 'mar' => 3,
        'april' => 4, 'abril' => 4, 'apr' => 4, 'may' => 5, 'mayo' => 5, 'june' => 6, 'hunyo' => 6, 'jun' => 6, 'july' => 7, 'hulyo' => 7, 'jul' => 7,
        'august' => 8, 'agosto' => 8, 'aug' => 8, 'september' => 9, 'setyembre' => 9, 'sept' => 9, 'sep' => 9, 'october' => 10, 'oktubre' => 10, 'oct' => 10,
        'november' => 11, 'nobyembre' => 11, 'nov' => 11, 'december' => 12, 'disyembre' => 12, 'dec' => 12,
    ];

    private const WEEKDAYS = [
        'monday' => 1, 'lunes' => 1, 'tuesday' => 2, 'martes' => 2, 'wednesday' => 3, 'miyerkules' => 3, 'miyerkoles' => 3, 'thursday' => 4, 'huwebes' => 4,
        'friday' => 5, 'biyernes' => 5, 'saturday' => 6, 'sabado' => 6, 'sunday' => 7, 'domingo' => 7,
    ];

    private const CHANNELS = [
        'online' => 'online(?: sales?| orders?)?', 'walk_in' => '(?:walk ?ins?|in ?store|physical store)(?: sales?| customers?)?',
        'TikTok' => 'tik ?tok', 'Facebook' => 'facebook|fb', 'Messenger' => 'messenger',
    ];

    /** Words that do not show which language the Owner is using. */
    private const NEUTRAL = ['sales', 'sale', 'inventory', 'stock', 'unpaid', 'best', 'seller', 'sellers', 'low', 'online', 'walk', 'in', 'last', 'this', 'week', 'month', 'year', 'today', 'yesterday', 'eh', 'compare', 'average', 'maanyag', 'total', 'product', 'products', 'update', 'ok', 'okay', 'price', 'tiktok', 'facebook', 'messenger'];

    /** Common misspellings are corrected only towards these words. */
    private const SPELLING = ['yesterday', 'inventory', 'sellers', 'selling', 'unpaid', 'balance', 'restock', 'products', 'average', 'compare', 'recently', 'lately', 'overview', 'summary'];

    /** Questions about selling patterns, read before the periods because "of the week" is not "this week". */
    private const PATTERN_TOPICS = [
        'busy_days' => [
            'phrases' => '(?:(?:which|what|whats|unsang|unsa nga|anong|is|are|was|were|our|my|the|best|busiest|strongest|slowest|quietest|top) )*(?:days?|adlaw(?:a)?|araw) (?:of|in|sa|ng) (?:the |a |usa ka |isang )?(?:week|semana|linggo)(?: (?:do|does|did|are|is|we|i|our|people|customers|buyers|they|most|usually|normally|often|typically|generally|sells?|sold|selling|buys?|bought|shop|makes?|the|best|more|sales?|busiest|strongest|busy|gets?|has|have|highest|money|ang|nga|na|og|ug|ng|mga|tawo|tao|kusog|mahalin|halin|benta|mabenta|malakas|bumibili|mamalit|pinaka\pL*))*'
                .'|(?:(?:do|does|did|how|are|is|we|i|our|sales?|people|customers|more|most|sells?|buys?|shop|busier|better|higher|stronger|usually|mas|ba|ang|kusog|mahalin|halin|benta|mabenta|malakas) )*(?:(?:on|during|in|sa|kapag|tuwing|every|kada|inig) )?(?:the )?(?:weekends|weekdays|weekend (?:or|vs|versus|o|ug|at|and) weekdays?|weekday (?:or|vs|versus|o|ug|at|and) weekends?)(?: (?:(?:or|than|vs|versus|compared?|to|over|kaysa|kay|o|on|during|the|sa|and) )*(?:weekends?|weekdays?))?|busiest weekdays?',
            'needs' => '/ (?:most|best|busiest|busier|strongest|slowest|quietest|sells?|sold|selling|buys?|bought|shop|sales?|pinaka\pL*|kusog|halin|mahalin|benta|mabenta|malakas|weekends?|weekdays?) /u',
            'unless' => '/ (?:this|last|past|next|coming|karong|ngayong|miaging|nakaraang) weekend /u',
        ],
        'busy_hours' => [
            'phrases' => '(?:(?:which|what|whats|unsang|unsa nga|anong|when|is|are|our|my|the|most) )*(?:(?:busiest|busy|peak|best|strongest|rush|slowest) )*(?:hours?|times?|oras(?:a)?)(?: of (?:the )?day)?(?: (?:do|does|did|are|is|we|i|our|people|customers|buyers|they|most|usually|normally|often|typically|generally|sells?|sold|selling|buys?|bought|buying|shop|shopping|come|the|best|more|sales?|busiest|strongest|busy|gets?|has|have|highest|in|ang|nga|na|og|ug|ng|mga|tawo|tao|kusog|mahalin|halin|benta|mabenta|malakas|bumibili|mamalit|palit|pinaka\pL*))*',
            'needs' => '/ (?:most|best|busiest|busy|peak|rush|strongest|slowest|usually|sells?|selling|buys?|buying|shop|pinaka\pL*|kusog|mabenta|malakas) /u',
            'unless' => '/ (?:many|every|last|first|next|this|same|some|any|long) times? /u',
        ],
    ];

    /** A question about the future. The answer is the same whatever else it says: only the pace so far is known. */
    private const FORECAST = '/ (?:forecast(?:ed|s)?|predict(?:ed|ion|ions)?|projected|projections?|at this (?:rate|pace)|(?:by|until|before) (?:the )?end of (?:the |this )?(?:month|week|year)|(?:continues?|keeps? (?:up|going)) like this) /u';

    /** Details the records have no field for, asked about as a ranking: "what color sells best?". */
    private const NOT_RECORDED = '/ (?:colou?rs?|kulay|kolor|sizes?|brands?|fabrics?|materials?|age groups?|genders?) /u';

    private const RANKING_CUE = '/ (?:(?:sells?|selling|sold) (?:the )?(?:best|most|fastest)|best ?sell(?:er|ers|ing)|most (?:sold|popular|bought)|popular|mabenta|pinakamabenta|kusog|mahalin|pinakakusog) /u';

    /** Garment names the Owner may use in place of the English word in the records. */
    private const GARMENTS = ['sayal' => 'skirt', 'palda' => 'skirt', 'bestida' => 'dress', 'blusa' => 'blouse', 'pantalon' => 'pants', 'sapatos' => 'shoes'];

    /** Topics that also need one of these words, because their phrases can mean something else. */
    private const TOPIC_NEEDS = [
        // "What day is it?" only becomes a sales question with a word like "best" or "sold".
        'best_day' => '/ (?:most|best|highest|strongest|biggest|top|busiest|pinaka\pL*) /u',
        'average_sale' => '/ (?:sales?|spends?|spending|pays?|per|kada|transactions?|orders?|basket|purchases?|benta|halin) /u',
        'worst_day' => '/ (?:worst|slowest|weakest|lowest|quietest|poorest|least|pinaka\pL*) /u',
        'new_products' => '/ (?:products?|items?|stocks?|clothes|arrivals?|produkto|butang|paninda|dating) /u',
    ];

    /** Topics in matching order: specific phrases come before the general words they contain. */
    private const TOPICS = [
        'profit' => 'net (?:income|profit)|gross profit|profits?(?: margins?)?|margins?|ganansya|ginansya|tubo',
        'unpaid_items' => '(?:(?:what|which|whats|list|show|unsa|unsang|unsay|ano|anong|alin|aling|ang|nga|mga|are|is|the|all|specific) )*(?:products?|items?|pieces?|clothes|things|goods|produkto|butang|paninda)(?: (?:is|are|were|the|that|which|still|in|on|from|of|my|our|your|yet|all|or|items?|products?|ang|nga|na|sa|ng|mga|pa|ba|kay))* (?:(?:unpaid|outstanding|uncollected)(?: (?:sales?|balances?|transactions?|orders?|ones))?|(?:not|havent|hasnt|isnt|arent)(?: been| yet| fully)* paid(?: for)?(?: yet)?|(?:wala|dili)(?: pa)? (?:nabayri|nabayran|mabayri|mabayran|nabayad|bayad)|(?:hindi|di)(?: pa)? (?:bayad|nababayaran|nabayaran))|(?:(?:what|which|whats|list|show|unsa|unsang|unsay|ano|anong|alin|aling|ang|nga|mga|are|is|the|all|specific) )*(?:unpaid|outstanding)(?: (?:sales?|orders?|transactions?))? (?:products?|items?|pieces?|clothes|things|goods|produkto|butang|paninda)',
        'sales_reasons' => '(?:why|nganong|ngano|bakit)(?: (?:are|is|were|was|did|do|man|kaya|ba|ang|so|ra|gamay|mahina|mababa|matumal|hinay|low|slow|down|lower|lowest|weak|bad|poor|drop|dropped|dropping|go|going|ubos|our|my|the|kaayo|lang|sales?|benta|halin|baligya|natin|nato|akong|atong|today|this|week|month|lately))+',
        'sold_list' => 'what(?: (?:items?|products?|clothes|things|all))*(?: (?:did|have|has|were|was))?(?: (?:we|i))? (?:sell|sold)(?! (?:best|most|the|well|more|fastest))|(?:unsa(?:y|ng)?|ano(?:ng)?)(?: (?:ang|mga|nga|na|ba|produkto|items?|products?|butang|among|atong|akong))* (?:nahalin|nabaligya|nabenta|naibenta)(?: (?:nato|natin|namo|namin|nako))?',
        'average_sale' => '(?:average|avg)(?: (?:amount|money|that|each|a|the|customers?|people|person|buyers?|do|does|they|usually|spends?|spending|spent|pays?|per|kada|sales?|transactions?|orders?|purchases?|visit))+|how much (?:do|does) (?:(?:each|a|an|the|our|my|average|typical) )*(?:people|customers?|buyers?|person) (?:(?:usually|normally|typically|generally) )*(?:spend|pay)(?: (?:per|each|every) (?:sale|order|visit|transaction|purchase|time))?(?: on average)?|(?:average|avg|mean) (?:sales?|order|transaction|basket|purchase|benta|halin)(?: (?:value|amount|size))?|(?:average|avg) (?:per|kada) (?:sale|transaction|order|customer)',
        'worst_day' => '(?:(?:which|what|whats|unsang|unsa nga|anong|is|was|our|my|the|ang) )*(?:worst|slowest|weakest|lowest|quietest|poorest|pinakahinay|pinakagamay|pinakaubos|pinakamahina(?:ng)?|pinakamababa(?:ng)?|pinakamatumal)(?: (?:sales?|selling|benta|halin|nga|na))* (?:days?|adlaw(?:a)?|araw)(?: (?:for|in) sales)?|(?:which|what|unsang|unsa nga|anong) (?:day|adlaw(?:a)?|araw)(?: (?:did|had|has|was|were|is|we|the|ang|our|my|nga|na|og|ug|ng|sa|sell|sold|make|made|earn|earned|sales?|benta|halin|money|worst|slowest|weakest|lowest|least|pinakahinay|pinakagamay|pinakaubos|pinakamahina|pinakamababa|pinakamatumal))+',
        'best_day' => '(?:which|what|unsang|unsa nga|anong) (?:day|adlaw(?:a)?|araw)(?: of the (?:week|month|year))?(?: (?:did|do|had|has|was|were|is|i|we|our|the|ang|my|sell|sold|make|made|earn|earned|sales?|benta|halin|most|best|highest|strongest|biggest|top|busiest|pinaka|pinakadako|pinakamalaki|pinakamataas|pinakamalakas|nga|sa|ng|good|money|got|get))+|(?:best|strongest|highest|busiest|biggest|top)(?: sales?)?(?: selling)? days?',
        'slow_movers' => '(?:(?:what|which|unsa(?:y)?|ano(?:ng)?|alin)(?: (?:products?|items?|stocks?|things?|clothes|ang|ay|nga|na|mga|butang))* )?(?:hasnt|havent|isnt|arent|didnt|not|never|dont|doesnt|hindi(?: na)?|di|dili|wala(?: pa)?|walay) (?:been |being |gyud |masyadong |kaayo |gaano |ma)?(?:selling|sold|sell|moving|moved|move|bought|mabenta|nabebenta|nabenta|benta|bumebenta|mahalin|nahalin|mapalit|ginapalit|halin)(?: (?:well|at all|much|fast|kaayo|pa))?|slow[ -]?(?:moving|selling)?[ -]?(?:movers?|sellers?|stocks?|items?|products?|inventory)|slow[ -]?moving|(?:dead|stuck|stale|old|aging) (?:stocks?|inventory|items?)|(?:worst|least|lowest)[ -]?(?:sellers?|selling|sold)(?: (?:products?|items?))?|hinay(?: nga)? (?:mahalin|mohalin)',
        'staff_sales' => '(?:who|kinsa|kinsang|sino|sinong)(?: (?:has|had|have|the|ang|ba|most|highest|best|more|recorded|records?|sold|sells?|made|makes?|handled|encoded|naka halin|nakahalin|nakabenta|pinakadaghan|pinakamaraming|og|ug|ng|nga|na|sales?|benta|halin|transactions?|cashier|seller|staff))+|(?:best|top|which|what) (?:cashiers?|staff|employees?)(?: (?:has|had|have|the|most|best|recorded|sold|sells?|made|sales?))*|(?:sales )?(?:per|by|kada) (?:cashier|staff|employee)',
        'top_categories' => '(?:(?:which|what|unsang|unsa nga|anong|aling) )?(?:(?:best|top|most popular)(?: selling)?|pinakamabenta(?: na| nga)?) categor(?:y|ies)|(?:which|what|unsang|unsa nga|anong|aling) (?:product )?(?:categor(?:y|ies)|kategorya)(?: (?:is|are|sells?|sold|selling|moves?|moving|has|have|makes?|made|earns?|earned|the|best|most|more|well|top|popular|fastest|money|sales?|kusog|mahalin|mabenta|pinakamabenta|pinakakusog|ang|nga|na|og|ug|halin|benta|kaayo|ba))+|(?:sales |sold )?(?:per|by|kada) (?:category|kategorya)',
        'top_earners' => '(?:(?:which|what|unsang|unsa nga|anong|aling|top|mga|my|our|the) )*(?:(?:products?|items?|produkto|paninda|butang|clothes) )?(?:(?:that|is|are|do|does|did|we|ang|nga|na) )*(?:(?:mak(?:es?|ing)|made|earn(?:s|ed|ing)?|brings? in|brought in|generat(?:es?|ed)) (?:us |me )?(?:the )?(?:most|more|highest|biggest)(?: (?:money|revenue|income|sales))?|(?:top|highest|biggest)[ -]?(?:earn(?:ers?|ing)|grossing)(?: (?:products?|items?))?|(?:pinakadako|pinakamalaki|pinakamataas)(?: (?:nga|na|ang|og|ug|ng))* (?:kita|halin|kinita))|best sellers? by (?:revenue|amount|value|money)',
        'price_extremes' => '(?:(?:which|what|unsang|unsa|unsay|anong|ano|is|are|ang|the|my|our|nga|na) )*(?:(?:products?|items?|produkto|butang|paninda) )?(?:(?:is|are|ang|the|nga|na) )*(?:most expensive|least expensive|priciest|cheapest|(?:highest|lowest)(?: priced?| prices?)|pinaka ?(?:mahal|barato|mura))(?: (?:nga|na|ang|of))*(?: (?:products?|items?|pieces?|produkto|butang|paninda|one|thing|clothes))?(?: (?:in|sa|we have in|of)(?: (?:the|my|our|atong|akong))? (?:stores?|shop|stocks?|inventory|tindahan))?',
        'units_sold' => '(?:how many|pila(?:y)?(?: ka)?(?: ka)?(?: buok)?|ilan(?:g)?)(?: (?:total|nga|na|ka))*(?: (?:items?|products?|pieces?|units?|pcs|clothes|butang|buok|piraso|produkto|paninda))(?: (?:did|do|have|has|had|were|was|are|is|we|i|ang|nga|na|ba|atong|akong|natin|nato|already|been|just))* (?:sell|sold|nahalin|nabaligya|halin|nabenta|benta|naibenta)|(?:total |number of )?(?:items?|units?|pieces?) sold',
        'discount_ideas' => '(?:(?:which|what|unsang|unsa nga|unsa|unsay|anong|ano|aling) )(?:(?:products?|items?|produkto|butang|paninda|stocks?) )?(?:(?:should|can|could|would|do|i|we|ang|nga|na|dapat|angay|pwede|puwede|kong|nakong|natin|nato|nating|natong|be|you) )*(?:put on sale|on sale|discount(?:ed)?|mark(?:ed)? ?down|i ?sale|i ?discount|i ?promo|go on sale)(?: (?:first|now|next))?',
        'best_sellers' => '(?:list |show )?(?:top|best)(?: (?:3|5|three|five))?(?: (?:products?|items?))(?: by (?:sales|units(?: sold)?))?|(?:list |show )?(?:top|best)(?: (?:5|five))?(?: best)? ?-?(?:sellers?|selling)(?: (?:products?|items?|clothes|ones?))?|bestsellers?|(?:most|more) (?:sold|popular|bought)(?: (?:products?|items?))?|(?:sold|sells?|selling|moved|moves|moving|bought) (?:the )?(?:best|most|fastest|well)|(?:fast|hot|popular)[ -]?(?:moving|selling|sellers?|movers?|items?|products?)|whats selling|(?:what|whats) (?:is |are |has been |been )?(?:selling|popular)|popular|pinaka ?(?:mabenta|mabaligya|mahalin|kusog(?: (?:mahalin|nga mahalin|halin))?|mabili|halin)|(?:kusog|paspas|dali)(?: nga| ra| kaayo| ang)* (?:mahalin|halin|mabaligya|mapalit)|mabenta|mabili|nag ?una sa baligya',
        'damaged' => 'damaged(?: (?:items?|stocks?|products?|goods|adjustments?))?|(?:naguba|guba|sira|nasira)(?: nga| na)?(?: (?:items?|produkto|stocks?))?',
        'adjustments' => '(?:stock|inventory)? ?adjustments?(?: totals?)?',
        'out_of_stock' => '(?:(?:is|are|were|completely|totally|already|now|that|list|show) )*(?:out of stocks?|sold out|no more stocks?|zero stocks?|no stocks? left|(?:wala nay|walay|wala nang|walang) stocks?)(?: (?:products?|items?|list))?',
        'new_products' => '(?:(?:products?|items?|stocks?|clothes|produkto|butang|paninda) )?(?:(?:was|were|did|we|i|have|has|been|that|just|nga|na) )*(?:newly |recently |just )?added(?: (?:products?|items?|stocks?))?(?: (?:to|in|into) (?:(?:the|our|my) )?(?:store|shop|inventory|system))?|(?:newest|latest|new|newly added|bag o(?:ng)?(?: nga)?|bagong|pinakabago(?:ng)?|pinakabag o(?: nga)?) (?:arrivals?|products?|items?|stocks?|clothes|produkto|butang|paninda|dating)',
        'low_stock' => '(?:low|short) or (?:out of|no) stocks?(?: (?:products?|items?|list))?|(?:list |show )?(?:low|short|running low|running short|running out|run out|run low|close to running out|down)(?: (?:in|on|of|to))? ?(?:the )?(?:stocks?|inventory|(?:their |its )?last pieces?)(?: (?:products?|items?|list))?|lowstock|low[ -]stock(?: (?:products?|items?|list))?|(?:is |are |were |starting to |close to |about to )*(?:running|run|runs) (?:low|short|out)(?: (?:on|of))?|(?:out of|no more|zero) stocks?|(?:almost |nearly )?(?:sold out|out of stock|gone)|(?:should |need(?:s|ed)? |must |have )*(?:to )?(?:be )?(?:restock(?:ed|ing)?|reorder(?:ed|ing)?|replenish(?:ed|ing|ment)?|re-?stock)(?: (?:first|soon|next|now))?|(?:malapit na(?:ng)?|paubos|papaubos|ubos)(?: na(?:ng)?)?(?: (?:maubos|mawala))?|(?:hapit|hapit na|hapit nang)(?: na)? (?:mahurot|maubos|mahutdan)|(?:nahurot|hurot)(?: na)?|(?:konti|kaunti|gamay|diyutay) na ?lang(?: ang)?(?: (?:stocks?|nahabilin))?|konti na lang ang stocks?',
        'unpaid' => '(?:the |any |all |our |my |total )*(?:unpaid|outstanding|pending|uncollected|receivables?|collectibles?)(?: (?:sales?|balances?|transactions?|orders?|amounts?|payments?|ones|totals?))?(?: balances?)?|(?:still |yet )?(?:owed|owing)(?: to (?:us|me))?|(?:waiting|left|yet) (?:to be paid|to collect|on)|(?:mga )?utang(?: (?:nga|na))? (?:wala|hindi|di)(?: pa)? ?(?:nabayri|nabayran|mabayri|mabayran|nabayad|bayad|nababayaran|nabayaran)|(?:hindi|di)(?: pa)?(?: \w{1,2})? ?(?:bayad|nababayaran|nabayaran|nagbabayad)|wala(?: pa)? ?(?:nabayri|nabayran|mabayri|mabayran|nabayad)|(?:mga )?utang|balances?',
        'activity' => '(?:what|whats|unsa(?:y)?|ano(?:ng)?|any)(?: (?:ang|mga|is|are|has|been|the|latest|new|nga|na))* (?:happen(?:ed|ing)?|nahitabo|nangyari|new|changed|going on|updates?|actions|activity|activities)|(?:store|shop|latest|recent)? ?activit(?:y|ies)',
        'overview' => 'what (?:should|do) (?:i|we) (?:need to )?know(?: about (?:the |my |our )?(?:store|shop|business))?|(?:how|hows|kumusta|kamusta|musta)(?: (?:is|are|s|do|does|did|has|have|been|things?|everything|the|my|our|ang|atong|akong|with|in|at|na|man|din|ating|was))* (?:stores?|shop|business|tindahan|negosyo|we|things|everything)(?: (?:doing|going|been|look(?:ing)?|natin|nato|ko|today|now|run(?:ning)?|perform(?:ing)?|do|did|okay|ok|good|fine|all))*|(?:is|are) (?:the |my |our )?(?:store|shop|business|we) (?:doing )?(?:okay|ok|good|fine|well|alright)|(?:quick |daily |store |shop |business |overall |big )*(?:overview|snapshot|summary|recap|rundown|picture|update)(?: (?:of|on|for|about) (?:the |my |our )?(?:whole )?(?:store|shop|business|day))?',
        'compare' => '(?:mataas|mababa|malaki|maliit|maganda|dako|gamay|taas|ubos|higher|lower|better|worse|up|down)(?: (?:ba|ang|ra|lang|ng|og|is|are|was|were|than|benta|halin|sales?|baligya|kita|natin|nato|atong|akong|ko|mo|na|naman|ngayon|karon|now))* (?:kumpara|kaysa|kay|than|compared)(?: (?:sa|to|with))?|(?:compared?|comparison|comparing|versus|vs|kumpara|ikumpara|itandi|pagkumpara)(?: (?:to|with|sa|against|between))?|(?:better|worse|higher|lower|more|less)(?: (?:or|than|nor))(?: (?:better|worse|higher|lower|more|less|before|usual))?|(?:up|down) or (?:up|down)|(?:going|gone|went) (?:up|down)|(?:improv(?:e|ed|ing)|grow(?:n|ing)?|grew|drop(?:ped|ping)?)|(?:mas )(?:maayo|dako|gamay|taas|ubos|mataas|mababa|malaki|maliit|maganda)(?: (?:ba|o|or)(?: (?:mas )?(?:gamay|dako|mababa|mataas|maliit|malaki|daot|pangit))?)?|difference|doing better|same (?:days|time|period)',
        'sales' => '(?:making|make) (?:good |any |enough |more |some )?(?:money|income)|sales?|sals|benta|bentahan|kinita|halin|nahalin|baligya|gibaligya|nabaligya|nabenta|revenue|earnings?|income|money (?:came|come|coming|comes) in|(?:did|do|have|has)? ?(?:we|i) (?:just )?(?:made?|make|earn(?:ed)?|sell|sold|brought in|bring in|took in|take in|gross(?:ed)?)|(?:make|made|earned|sold|sell)(?: (?:much|any))?|(?:number of )?transactions|kita',
        'inventory' => 'in (?:the )?(?:stock|inventory)|(?:invntory|inventory|imbentaryo|stocks?|stok)(?: (?:value|worth|levels?|status|on hand|picture|totals?))*|(?:active )?(?:products?|produkto|items?|pieces?|units?|goods|paninda)(?: (?:in (?:the )?(?:store|shop)|on hand))?|on the shelves|stock value',
    ];

    /** Words that carry no scope of their own. Anything outside this list keeps the turn out of the quick path. */
    private const FILLER = [
        // English
        'a', 'an', 'the', 'our', 'my', 'your', 'we', 'i', 'us', 'me', 'you', 'is', 'are', 'was', 'were', 'be', 'been', 'am', 'do', 'does', 'did', 'have', 'has', 'had', 'it', 'its', 'im',
        'please', 'pls', 'plz', 'kindly', 'can', 'could', 'would', 'should', 'show', 'tell', 'give', 'get', 'got', 'see', 'check', 'know', 'want', 'need', 'like', 'let', 'look', 'looks', 'looking', 'read', 'find', 'summarize', 'summarise', 'quick', 'quickly',
        'just', 'so', 'far', 'now', 'right', 'currently', 'current', 'still', 'yet', 'already', 'total', 'totals', 'overall', 'number', 'numbers', 'figures', 'figure', 'amount', 'count', 'status', 'worth', 'value',
        'of', 'for', 'in', 'on', 'at', 'to', 'and', 'or', 'with', 'about', 'what', 'whats', 'which', 'how', 'hows', 'much', 'many', 'there', 'here', 'any', 'anything', 'some', 'all', 'everything', 'up', 'then', 'also', 'too', 'again', 'that', 'this', 'those', 'these', 'them', 'they', 'as',
        'ok', 'okay', 'hey', 'hi', 'hello', 'maanyag', 'um', 'uh', 'hmm', 'btw', 'curious', 'wondering', 'good', 'great', 'nice', 'fine', 'perfect', 'yes', 'yeah', 'yep', 'sure', 'from', 'fare', 'go', 'going', 'doing', 'soon', 'money', 'come', 'came', 'lang', 'store', 'shop', 'business', 'products', 'product', 'items', 'item', 'things', 'one', 'ones', 'out', 'actually', 'maybe', 'today', 'left', 'holding', 'lets', 'say', 'sorry', 'meant', 'mean', 'ask', 'asking', 'regarding',
        // Cebuano
        'kabuok', 'buok', 'nabilin', 'daghan', 'ang', 'sa', 'nga', 'og', 'ug', 'pay', 'ko', 'ako', 'akong', 'nako', 'ka', 'ta', 'tag', 'atong', 'ato', 'nato', 'natong', 'na', 'nang', 'pa', 'ba', 'bay', 'man', 'ra', 'gud', 'gyud', 'mga', 'si', 'imong', 'imo', 'ni', 'kini', 'kana', 'karon', 'karong', 'tanan', 'tanang', 'kinatibuk', 'kinatibukan', 'kinatibukang', 'pila', 'pilay', 'unsa', 'unsay', 'unsang', 'palihug', 'palihog', 'pwede', 'ipakita', 'pakita', 'naa', 'naay', 'aduna', 'butang', 'tindahan', 'negosyo', 'dayon', 'diay', 'nahabilin', 'kaayo', 'ingna', 'tagpila', 'giingon', 'oo', 'sige',
        // Tagalog
        'marami', 'maraming', 'ng', 'po', 'opo', 'natin', 'namin', 'akin', 'ano', 'anong', 'ilan', 'ilang', 'magkano', 'yung', 'iyong', 'naman', 'paki', 'pakitingnan', 'tingnan', 'lahat', 'kabuuan', 'kabuuang', 'kumusta', 'kamusta', 'musta', 'mayroon', 'laman', 'meron', 'ngayon', 'o', 'eh', 'yan', 'ito', 'ating', 'din', 'rin', 'nga', 'at', 'para', 'ay', 'noong', 'nung', 'nitong',
    ];

    /** Words that name a wish for advice rather than a figure. */
    private const ADVICE = '(?:(?:any|some|more|a few|got any|have any|do you have) )*(?:tips?|ideas?|advice|suggestions?|recommendations?)(?: (?:to|for|on|how to|about|para sa))?(?: (?:move|sell|clear|push|increase|boost|improve|grow))?(?: more)?|(?:how|paano|unsaon)(?: (?:can|could|do|should|to|i|we|ko|natin|nato|pag|ba|nga))* (?:move|sell more|increase|boost|improve|grow|raise|push|clear|mapataas|mapadami|mapadaghan|mapausbaw|palakasin|pataasin|pagpadaghan|pagpataas|pagpadako|pagpausbaw|padaghanon|pataason)|(?:increase|boost|improve|grow|raise) (?:the |my |our )?|what should (?:i|we) (?:do|focus on)(?: (?:today|next|first|about))?|sell more|(?:unsa|ano)(?: (?:ang|ba|dapat))* (?:akong|kong|nakong|among|natin)? ?(?:buhaton|gawin)';

    private const CEBUANO = ['apila', 'iapil', 'apil', 'butangi', 'dugangi', 'tangtanga', 'tanggala', 'kuhaa', 'tambag', 'kabuok', 'nabilin', 'sayal', 'orasa', 'pinakakusog', 'pinakahinay', 'gikapoy', 'kapoy', 'kadiyot', 'ugma', 'unya', 'nindot', 'nimo', 'imo', 'kang', 'ganahan', 'kinahanglan', 'kinsa', 'tawo', 'ngalan', 'barato', 'adlaw', 'adlawa', 'ako', 'akong', 'atong', 'aduna', 'baligya', 'bulan', 'bulana', 'butang', 'daghan', 'diay', 'gahapon', 'gamay', 'halin', 'hapit', 'hinay', 'hurot', 'imong', 'ipakita', 'kaayo', 'kagahapon', 'kanang', 'karon', 'karong', 'kinatibuk', 'kusog', 'mahalin', 'mahurot', 'miaging', 'naa', 'naay', 'nahabilin', 'nahalin', 'nahitabo', 'nahurot', 'nako', 'nato', 'ngano', 'nganong', 'niaging', 'og', 'palihug', 'palihog', 'pila', 'pilay', 'semana', 'semanaha', 'tagpila', 'tanan', 'tanang', 'tuig', 'tuiga', 'ug', 'unsa', 'unsang', 'unsaon', 'unsay', 'wala', 'walay', 'asa', 'giunsa', 'salamat kaayo', 'dili', 'gyud', 'buntag', 'maayong', 'himoi', 'himoa', 'himuan', 'himo', 'kog', 'ato', 'mubo', 'pud', 'pod', 'sab', 'ra', 'nya', 'tagai', 'tabangi', 'buhaton', 'nimog', 'bitaw', 'mao', 'ingon'];

    private const TAGALOG = ['nung', 'oras', 'bumibili', 'pinakamalakas', 'pinakamahina', 'palda', 'pagod', 'kong', 'kami', 'tayo', 'sobra', 'sana', 'kasi', 'mong', 'ikaw', 'bukas', 'maganda', 'puwede', 'sino', 'tao', 'pangalan', 'mura', 'pinakamura', 'aling', 'akin', 'alin', 'ano', 'anong', 'araw', 'ating', 'bakit', 'benta', 'buwan', 'dapat', 'din', 'gawin', 'hindi', 'ilan', 'ilang', 'kabuuan', 'kahapon', 'kaunti', 'kinita', 'konti', 'lahat', 'linggo', 'mabenta', 'magkano', 'malapit', 'maubos', 'mayroon', 'meron', 'nabenta', 'nakaraang', 'naman', 'namin', 'nangyari', 'natin', 'ng', 'ngayon', 'ngayong', 'paano', 'paki', 'pakitingnan', 'paubos', 'pinakamabenta', 'po', 'saan', 'taon', 'ubos', 'yung', 'magandang', 'umaga', 'gabi', 'gawan', 'gawa', 'bang', 'iksian', 'ikli', 'haba', 'ito', 'iyon', 'yun', 'yan', 'nakakapagod', 'walang', 'pwedeng', 'tulungan', 'sabihin'];

    /** Product questions are recognized by one of these words, or by the product name standing alone. */
    private const PRICE_CUE = '/ (?:price|prices|cost|costs|presyo|tagpila|magkano|how much (?:is|are|for|does)) /u';

    private const STOCK_WORDS = ['stock', 'stocks', 'left', 'available', 'remaining', 'nahabilin', 'natira', 'natitira', 'price', 'prices', 'cost', 'costs', 'presyo', 'sold', 'sell', 'selling', 'carry', 'pieces', 'units', 'inventory'];

    /**
     * @param  array<string, mixed>|null  $context  The trusted visit context from the previous turn.
     * @return array{topics: list<string>, periods: list<string>, language: 'en'|'ceb'|'tl', residue: list<string>, text: string, advice: bool, wants_price: bool, channel: ?string, price: array{min: ?int, max: ?int}|null}
     */
    public function parse(string $turn, ?array $context = null): array
    {
        $text = $this->normalize($turn);
        $language = $this->language($text, $context);

        // "Good morning Maanyag, how are sales?" is a question with a greeting in front.
        $text = preg_replace('/^(?: (?:hi|hello|hey|good (?:morning|afternoon|evening)|maayong (?:buntag|hapon|gabii)|magandang (?:umaga|hapon|gabi)|thanks|thank you|salamat)(?: there)?(?: maanyag)?)+ (?=\pL)/u', ' ', $text) ?? $text;
        $original = $text;
        $channel = null;
        $periods = [];
        $topics = [];

        $asksWhy = $this->take('/ '.self::group(self::TOPICS['sales_reasons']).'(?= )/u', $text, requireAnyOf: '/ (?:sales?|benta|halin|baligya|kita) /u');

        if ($asksWhy) {
            $topics[] = 'sales_reasons';
        }

        if (preg_match(self::FORECAST, $text) === 1 && preg_match('/ (?:sales?|sell|make|earn|money|income|revenue|benta|halin|kita) /u', $text) === 1) {
            $topics[] = 'forecast';
        }

        if (preg_match(self::NOT_RECORDED, $text) === 1 && preg_match(self::RANKING_CUE, $text) === 1) {
            $topics[] = 'not_recorded';
        }

        // "So, or not?" at the end of a question adds nothing to it.
        $text = preg_replace('/ or (?:nah|not|no|what|naw)(?= $)/u', '', $text) ?? $text;
        $price = $this->takePrice($text);

        foreach (self::PATTERN_TOPICS as $topic => $rule) {
            if (preg_match($rule['unless'], $text) !== 1 && $this->take('/ '.self::group($rule['phrases']).'(?= )/u', $text, $rule['needs'])) {
                $topics[] = $topic;
            }
        }

        foreach (self::PERIODS as $period => $phrases) {
            if ($this->take('/ '.self::group($phrases).'(?= )/u', $text)) {
                $periods[] = $period;
            }
        }

        $periods = [...$periods, ...$this->takeDays($text), ...$this->takeMonths($text)];

        foreach (self::CHANNELS as $name => $phrases) {
            if ($this->take('/ (?:(?:from|on|sa|through|via) )?'.self::group($phrases).'(?= )/u', $text)) {
                // "Online TikTok sales" is TikTok; two different platforms are not one question.
                $channel = $channel === null || $channel === 'online' ? $name : 'several';
            }
        }

        if ($channel !== null && ! str_contains($text, ' sale') && preg_match('/ (?:sales?|orders?) /u', $original) === 1) {
            $text .= 'sales ';
        }
        $advice = $this->take('/ '.self::group(self::ADVICE).' ?(?= |$)/u', $text);

        foreach (self::TOPICS as $topic => $phrases) {
            // "Almost out of stock" and "low or out of stock" ask about what is running low.
            if ($topic === 'sales_reasons' || ($topic === 'out_of_stock' && preg_match('/ (?:almost|nearly|soon|low|about|close|running|hapit|malapit) /u', $text) === 1)) {
                continue;
            }

            if ($this->take('/ '.self::group($phrases).'(?= )/u', $text, self::TOPIC_NEEDS[$topic] ?? null)) {
                $topics[] = $topic;
            }
        }

        $residue = array_values(array_diff(explode(' ', trim($text)), self::FILLER, ['']));

        // "How much should we sell?" asks for a target, not for the recorded total.
        if (! $advice && preg_match('/ (?:should|would|could) (?:we|i) (?:make|sell|earn)/u', $original) === 1) {
            $residue[] = 'should';
        }

        return [
            'topics' => $topics,
            'periods' => $periods,
            'language' => $language,
            'residue' => $residue,
            'text' => trim($original),
            'advice' => $advice,
            'wants_price' => preg_match(self::PRICE_CUE, $original) === 1,
            'channel' => $channel,
            'price' => $price,
        ];
    }

    /**
     * A price limit such as "under 300 pesos" or "between 200 and 500". A number of pieces is not a price.
     *
     * @return array{min: ?int, max: ?int}|null
     */
    private function takePrice(string &$text): ?array
    {
        $number = '(?:php )?p?(\d{1,3}(?: \d{3})+|\d{2,6})(?: (?:pesos?|php|piso))?(?! (?:pieces?|pcs|units?|stocks?|left|items?|products?|sales?|sold|days?|ka|na|buok|piraso) )';
        $lead = '(?:(?:that|which|nga|na|is|are|costs?|priced?|selling|for|at|mas) )*';
        $patterns = [
            'range' => $lead.'(?:between|from) '.$number.' (?:and|to) '.$number,
            'max' => $lead.'(?:under|below|less than|cheaper than|lower than|up to|at most|not more than|no more than|ubos sa|barato (?:pa )?sa|mura (?:pa )?sa|mababa sa|wala pang|hindi lalampas (?:sa|ng))(?: (?:than|sa))? '.$number,
            'min' => $lead.'(?:over|above|more than|higher than|at least|labaw sa|sobra sa|mahal (?:pa )?sa|higit sa|lampas sa) '.$number,
        ];

        foreach ($patterns as $kind => $pattern) {
            if (preg_match('/ '.$pattern.'(?= )/u', $text, $match) === 1) {
                $this->take('/ '.$pattern.'(?= )/u', $text);
                $first = (int) str_replace(' ', '', $match[1]);

                return match ($kind) {
                    'range' => ['min' => min($first, (int) str_replace(' ', '', $match[2])), 'max' => max($first, (int) str_replace(' ', '', $match[2]))],
                    'max' => ['min' => null, 'max' => $first],
                    default => ['min' => $first, 'max' => null],
                };
            }
        }

        return null;
    }

    /**
     * Local garment names in the words the product records use.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    public function inRecordWords(array $words): array
    {
        return array_map(fn (string $word): string => self::GARMENTS[$word] ?? $word, $words);
    }

    /**
     * Words that could name a product: everything that is not filler, a period or a stock word.
     *
     * @return list<string>
     */
    public function productWords(string $turn): array
    {
        $text = $this->normalize($turn);

        foreach (self::PERIODS as $phrases) {
            $this->take('/ '.self::group($phrases).'(?= )/u', $text);
        }

        $this->takeDays($text);
        $this->takeMonths($text);
        $this->take('/ (?:'.self::TOPICS['sales'].')(?= )/u', $text);
        $words = array_diff(explode(' ', trim($text)), self::FILLER, self::STOCK_WORDS, ['', 'category', 'nabenta', 'nahalin']);

        return array_values(array_unique($words));
    }

    /**
     * Weekdays mean the most recent one; exact dates without a year mean the latest past date.
     * Both become "day:2026-12-07". Impossible or future dates are left in the turn.
     *
     * @return list<string>
     */
    private function takeDays(string &$text): array
    {
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $months = implode('|', array_keys(self::MONTHS));
        $found = [];

        $datePattern = '/ (?:(?:on|sa|noong|for|of|last|niadtong) )?(?:('.$months.') ([1-9]|[12]\d|3[01])(?:st|nd|rd|th)?|([1-9]|[12]\d|3[01])(?:st|nd|rd|th)? (?:of )?('.$months.'))(?: (20\d{2}))?(?= )/u';
        while (count($found) < 3 && preg_match($datePattern, $text, $match) === 1) {
            $month = self::MONTHS[$match[1] !== '' ? $match[1] : $match[4]];
            $day = (int) ($match[2] !== '' ? $match[2] : $match[3]);
            $year = (int) ($match[5] ?? 0) ?: $today->year;

            if (! checkdate($month, $day, $year)) {
                break;
            }

            $date = CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'Asia/Manila');
            $date = $date->greaterThan($today) && ($match[5] ?? '') === '' ? $date->subYear() : $date;

            if ($date->greaterThan($today) || ! checkdate($month, $day, $date->year)) {
                break;
            }

            $found[] = 'day:'.$date->toDateString();
            $text = preg_replace($datePattern, '', $text, 1) ?? $text;
        }

        $weekdayPattern = '/ (?:(?:on|last|this|sa|noong|niadtong|nitong|para sa) )*('.implode('|', array_keys(self::WEEKDAYS)).')(?= )/u';
        while (count($found) < 3 && preg_match('/ (?:every|next|coming|kada|matag|bawat|sunod) /u', $text) !== 1 && preg_match($weekdayPattern, $text, $match) === 1) {
            $daysBack = ($today->dayOfWeekIso - self::WEEKDAYS[$match[1]] + 7) % 7;
            $found[] = 'day:'.$today->subDays($daysBack === 0 && str_contains($match[0], ' last ') ? 7 : $daysBack)->toDateString();
            $text = preg_replace($weekdayPattern, '', $text, 1) ?? $text;
        }

        return $found;
    }

    /**
     * Named months ("in May", "November sales", "March 2026") become "month:5" or "month:3:2026".
     * A month followed by a day number is left alone, so an exact date keeps its own handling.
     *
     * @return list<string>
     */
    private function takeMonths(string &$text): array
    {
        $found = [];
        $names = implode('|', array_diff(array_keys(self::MONTHS), ['may', 'mar', 'jan', 'jun', 'jul', 'dec', 'sep', 'oct', 'nov', 'apr', 'aug', 'feb']));
        $short = 'may|mar|jan|jun|jul|dec|sep|oct|nov|apr|aug|feb';

        // "May" is also a helper word, so it counts as a month only where a month would stand.
        $pattern = '/ (?:(?:in|for|of|last|during|since|sa|noong|to|vs|versus|and|with) ('.$names.'|'.$short.')|('.$names.')|('.$short.')(?= (?:sales?|benta|halin|\d{4}) ))(?: (20\d{2}))?(?= )(?! (?:[1-9]|[12]\d|3[01]) )/u';

        while (count($found) < 3 && preg_match($pattern, $text, $match) === 1) {
            $month = self::MONTHS[$match[1] ?: ($match[2] ?: $match[3])];
            $found[] = 'month:'.$month.(($match[4] ?? '') === '' ? '' : ':'.$match[4]);
            $text = preg_replace($pattern, '', $text, 1) ?? $text;
        }

        // Elsewhere "may" is the English helper ("may I see") or the Tagalog "there is".
        $text = preg_replace('/^ may(?= )| may(?= (?:i|we|malapit|natitira|natira|mga|stock|utang|paubos|tip|pa) )/u', '', $text) ?? $text;

        return $found;
    }

    private function correctSpelling(string $text): string
    {
        return ' '.implode(' ', array_map(function (string $word): string {
            if (mb_strlen($word) < 6 || in_array($word, self::SPELLING, true)) {
                return $word;
            }

            foreach (self::SPELLING as $correct) {
                if ($word[0] === $correct[0] && levenshtein($word, $correct) === 1 && $word !== $correct.'s' && $word.'s' !== $correct) {
                    return $correct;
                }
            }

            return $word;
        }, explode(' ', trim($text)))).' ';
    }

    public function normalize(string $turn): string
    {
        $text = mb_strtolower(str_replace(['’', '‘', '`'], "'", $turn));
        $text = preg_replace("/(?<=\pL)'(?:s|re|ve|m|d|ll)(?![\pL])/u", '', $text) ?? $text;
        $text = str_replace("'", '', $text);
        $text = ' '.trim(preg_replace('/[^\pL\pN]+/u', ' ', $text) ?? $text).' ';

        return $this->correctSpelling(str_replace([' by the way ', ' as of now '], ' ', $text));
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return 'en'|'ceb'|'tl'
     */
    public function language(string $turn, ?array $context = null): string
    {
        $words = explode(' ', trim($this->normalize($turn)));
        $cebuano = count(array_intersect($words, self::CEBUANO));
        $tagalog = count(array_intersect($words, self::TAGALOG));

        if ($cebuano > 0 || $tagalog > 0) {
            return $cebuano >= $tagalog ? 'ceb' : 'tl';
        }

        // "Robot ka ba?" is Tagalog word order and "robot ba ka?" is Cebuano.
        if (preg_match('/ (ka ba|ba ka)(?: |$)/u', ' '.implode(' ', $words).' ', $order) === 1) {
            return $order[1] === 'ba ka' ? 'ceb' : 'tl';
        }

        // Short, language-neutral turns ("last month?", "sales") keep the language of the conversation.
        if (array_diff($words, self::NEUTRAL, array_keys(self::MONTHS)) === []) {
            return match ($context['recent_language'] ?? null) {
                'ceb' => 'ceb',
                'mixed' => 'tl',
                default => 'en',
            };
        }

        return 'en';
    }

    private static function group(string $phrases): string
    {
        return '(?:'.$phrases.')';
    }

    private function take(string $pattern, string &$text, ?string $requireAnyOf = null): bool
    {
        if (preg_match($pattern, $text, $match) !== 1 || trim($match[0]) === ''
            || ($requireAnyOf !== null && preg_match($requireAnyOf, $match[0].' ') !== 1)) {
            return false;
        }

        $text = preg_replace('/ +/u', ' ', preg_replace($pattern, ' ', $text) ?? $text) ?? $text;

        if (! str_starts_with($text, ' ')) {
            $text = ' '.$text;
        }

        if (! str_ends_with($text, ' ')) {
            $text .= ' ';
        }

        return true;
    }
}
