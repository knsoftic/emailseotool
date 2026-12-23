<?php

namespace App\Support;

/**
 * APIs for website scores (DA, PA, Spam, DR) found on RapidAPI, with their
 * free and cheapest plans as read on 23 Dec 2026, for Admin > Beta >
 * SEO API list. Plans can change; the links open the live pages.
 */
class SeoApiCatalog
{
    public const CHECKED_ON = '23 Dec 2026';

    public const GROUPS = [
        'moz' => ['DA, PA and Spam (Moz)', 'bi-bar-chart'],
        'dr' => ['DR (Ahrefs)', 'bi-graph-up-arrow'],
        'all' => ['All scores in one API', 'bi-stars'],
        'other' => ['Outside RapidAPI', 'bi-globe2'],
    ];

    /**
     * group, name, link, gives, free plan, cheapest paid plans, note
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6?: string}>
     */
    public const APIS = [
        ['moz', 'Check DA PA - Moz Metrics', 'mrsonj/api/check-da-pa-moz-metrics', 'DA, PA', '20 a day (~600 a month)', '$4.99 = 8,000 · $29.99 = 50,000'],
        ['moz', 'Moz DA/PA/SPAM SCORE', 'watermark/api/moz-da-pa-spam-score', 'DA, PA, Spam', '200 a month', '$19 = 10,000 · $49 = 40,000'],
        ['moz', 'Moz', 'jobykjoseph10/api/moz8', 'DA, PA, Spam, backlinks', '25 a month', '$20 = 10,000 · $50 = 30,000'],
        ['moz', 'Moz DA PA low cost', 'sunnyocean/api/moz-da-pa-low-cost', 'DA, PA, Spam', '10 a month', '$5 = 999 · $9 = 2,800 · $15 = 9,000', 'Paid plans need a key bought from the provider.'],
        ['moz', 'Domain DA - PA Check', 'pushkarsingh32/api/domain-da-pa-check2', 'DA, PA, Spam', '100 a month', '$2.99 = 2,000 · $9.99 = 15,000', 'Works only 44% of the time.'],
        ['moz', 'Moz Domain & Page authority', 'environmentn1t21r5/api/moz-domain-page-authority', 'DA, PA', '10 a day', '$9.99 = 2,000 · $15 = 5,000'],
        ['moz', 'Moz DA PA', 'oceanrock/api/moz-da-pa1', 'DA, PA, Spam', '10 a month', '$22 = 7,000 · $49 = 25,000'],
        ['moz', 'Moz DA/PA/Spam Score', 'jobykjoseph10/api/moz-da-pa-spam-score1', 'DA, PA, Spam', '10 a month', '$10 = 1,500 · $20 = 4,000'],
        ['moz', 'Moz URL Metrics', 'Glavier/api/moz-url-metrics', 'DA, PA, Spam (50 at once)', '10–15 a month', '$20 = 1,000–2,000'],
        ['moz', 'MOZ V2 URL Metrics API', 'pawanjadam1/api/moz-v2-url-metrics-api', 'DA, PA, Spam', '5 a month', '$50 = 100 a day'],
        ['moz', 'Bulk Domain DA - PA Check', 'ayushsomanime/api/bulk-domain-da-pa-check', 'DA, PA, Spam (10 at once)', '10 a month', '$19.99 = 400 · $49.99 = 5,000'],
        ['moz', 'Moz DA PA - Batch', 'oceanrock/api/moz-da-pa-batch', 'DA, PA', '3 a month', '$49 = 3,000'],
        ['moz', 'Bulk Domain DA PA Check', 'oceanrock/api/bulk-domain-da-pa-check1', 'DA, PA', '4 a month', '$14 = 500 · $49 = 3,000'],
        ['moz', 'Moz DA PA Extended', 'oceanrock/api/moz-da-pa-extended', 'DA, PA, Brand Authority, Spam', '5 a month', '$24 = 7,000'],
        ['moz', 'Moz DA PA Checker', 'skdeveloper/api/moz-da-pa-checker', 'DA, PA', '3 a month', '$12.99 = 3,500'],
        ['moz', 'Moz DA PA Checker (Lalo)', 'laloapidev/api/moz-da-pa-checker14', 'DA, PA', '3 a month', '$12.99 = 3,500'],
        ['moz', 'Fast Moz DA PA Checker', 'ksdeveloper/api/fast-moz-da-pa-checker', 'DA, PA', '3 a month', '$12.99 = 3,500'],
        ['moz', 'Bulk Moz Da PA Checker (Lalo)', 'laloapidev/api/bulk-moz-da-pa-checker4', 'DA, PA', '3 a month', '$12.99 = 2,500'],
        ['moz', 'Bulk Moz Da PA Checker (Keshav)', 'Keshavdev/api/bulk-moz-da-pa-checker2', 'DA, PA', '3 a month', '$12.99 = 2,500'],
        ['moz', 'Bulk Moz Da PA Checker (Krishna)', 'krishnaapidev/api/bulk-moz-da-pa-checker5', 'DA, PA', '3 a month', '$12.99 = 2,500'],

        ['dr', 'Ahrefs Domain Research', 'seodataset/api/ahrefs-domain-research', 'DR', '250 a month', '$9 = 10,000 · $29 = 35,000'],
        ['dr', 'Ahrefs X', 'apivantage/api/ahrefs-x', 'DR, Ahrefs Rank', '250 a month', '$15 = 15,000 · $50 = 75,000'],
        ['dr', 'SEO Intelligence', 'karmalabs/api/seo-intelligence', 'DR, Ahrefs Rank', '50 a day (~1,500 a month)', '$9.99 = 10,000'],
        ['dr', 'SEO API - DR, RD, Rank', 'apiverse1-apiverse-default/api/seo-api-dr-rd-rank-keywords-backlinks1', 'DR, Ahrefs Rank', '100 a month', '$9 = 5,000'],
        ['dr', 'SEO API - DR, RD, Keywords', 'gtownapi/api/seo-api-dr-rd-keywords-backlinks', 'DR, Ahrefs Rank', '50–500 a month', '$8.99 = 7,500'],
        ['dr', 'Ahrefs Domain Rating DR SEO Score', 'ahmadshakeel/api/ahrefs-domain-rating-dr-seo-score', 'DR', '25 a month', '$5 = 2,000 · $15 = 8,000'],
        ['dr', 'Ahrefs Metrics Lookup', 'zeu.thunder/api/ahrefs-metrics-lookup', 'DR, UR, Ahrefs Rank', '25 a month', '$2.99 = 3,000 · $14.99 = 16,000'],
        ['dr', 'Ahrefs SEO Metrics', 'scrapier-scrapier-default/api/ahrefs-seo-metrics-api', 'DR, backlinks, traffic', '200 a month', '$19 = 13,000'],
        ['dr', 'SEO API - DR, RD, Rank (gtownapi)', 'gtownapi/api/seo-api-dr-rd-rank-keywords-backlinks', 'DR, Ahrefs Rank', '50–600 a month', '$9.99 = 7,500'],
        ['dr', 'Ahrefs URL Research', 'seodataset/api/ahrefs-url-research', 'UR, backlinks, traffic', '250 a month', '$9 = 5,000'],

        ['all', 'Domain Metrics Check', 'titan-dev-squad-titan-dev-squad-default/api/domain-metrics-check', 'DA, PA, Spam, DR, TF, CF, traffic', '25 a month', '$7.49 = 1,200 · $16.99 = 3,000 · $59.99 = 15,000'],
        ['all', 'SEO Traffic & Authority', 'ayushsomanime/api/seo-traffic-authority', 'DR, UR, DA, PA (no Spam)', '50 a month', '$9.99 = 5,000'],
        ['all', 'Domain Authority API - DR, DA, TF & Authority Score', 'ahmadshakeel/api/domain-authority-api-dr-da-tf-authority-score', 'DR, DA, TF, Authority Score', '5 a month', '$14 = 700'],
        ['all', 'DA, DR & TF Website SEO Authority', 'ahmadshakeel/api/da-dr-tf-website-seo-authority', 'DA, DR, TF, CF', '5 a month', '$9 = 1,500'],

        ['other', 'Open PageRank', 'https://keywordseverywhere.com/account/openpagerank', 'Open PageRank 0–10, world rank', '30,000 domains a month', 'Paid plans on Keywords Everywhere', 'The free key works only from the server IP 187.77.138.214.'],
    ];

    /** Full page link: RapidAPI slugs get rapidapi.com in front. */
    public static function link(string $path): string
    {
        return str_starts_with($path, 'https://') ? $path : 'https://rapidapi.com/'.$path;
    }

    public static function pricing(string $path): ?string
    {
        return str_starts_with($path, 'https://') ? null : self::link($path).'/pricing';
    }
}
