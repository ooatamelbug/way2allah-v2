# Khotab download links — data quality report

**Date:** 2026-11-26 · **Baseline:** `main` at `8fc84f8` · **Scope:** stored `nuke_islamic_khotab.link` values of visible materials in visible series (local `olddb` copy). **Read-only**: no record was changed; every action below is an editorial recommendation for the owner. Production data may differ.
**Context:** ADR-GRX-03 (`grx-export-solution-design.md` §15). The GRX export never repairs or replaces a stored link; this report is the separate editorial path.

## 1. Summary

| Classification | Materials | Editorial action |
|---|---|---|
| archive.org path without host (`/download/{item}/{file}`, `/{n}/items/{item}/{file}`) | 62 | **61 verified**: the file exists in the archive.org item's listing → correct to `https://archive.org` + path; 1 not in its listing → manual lookup |
| bare value (file name or size, no path) | 21 | manual lookup |
| free text (not a URL) | 34 | manual lookup (often the material's title or pasted page text, e.g. #188936 ≈ 4 KB) |
| empty | 23 | manual lookup; consider hiding the material if no source exists |
| malformed host | 3 | 2 verified corrections (#12317, #108977); #124918 manual lookup |
| doubled scheme (`httpshttps://`) | 1 | verified correction (#109020) |
| **Total** | **144** | **64 corrections verified**; 80 need manual lookup |

## 2. Are relative paths supported by any download mechanism?

| Mechanism | How a stored link without scheme/host is handled | Evidence | Result for these values |
|---|---|---|---|
| Laravel individual download `/khotab-download-{id}.htm` | `ArchiveOrgLink::normalize()` returns a host-less link unchanged; `ProxiedDownloadStreamer::stream()/head()` treats any non-`http(s)` link as a **local file path** (`is_file($link)`) and otherwise answers 404 | `KhotabItemController.php:208-251`, `app/Support/Media/ArchiveOrgLink.php`, `app/Support/Downloads/ProxiedDownloadStreamer.php:187-208` | 404 — none exists as a local file |
| Gen 2 (legacy) download `khotab-download-{id}.htm` → `khotab/item.php?op=getit` | `download_khotab()` opens the stored link with `fopen($_link, 'rb')` (local path relative to the script directory) | `7amlat/.htaccess:208`, `khotab/item.php:19-21`, `khotab/functions.php` `download_khotab()` | 500 / 404 — none exists locally |
| Khotab GRX export | writes the stored value verbatim in `URL:` | `CategoryDownItemsController` | GetRight receives a relative path with no host [U: GetRight behaviour] |

**Local file check:** none of the 83 values exists as a file under the Gen 2 root, its `khotab/` directory, the Laravel `public/` directory, `legacy-project` or `old-project`. Production file systems were not examined (no production access). Conclusion on local evidence: **no current or legacy mechanism serves these 83 values**; 61 of them are recoverable archive.org files.

## 3. Other potentially invalid links (not in the 144; for information)

| Observation | Materials | Note |
|---|---|---|
| `archive.org/details/…` page URLs (with `#`) | 3 | web pages, not files |
| old OLD-site `modules.php?…` links | 19 | the OLD application's own URLs |
| retired `ia*.us.archive.org/{n}/items/…` hosts | several (e.g. #2941) | answer 500; the Laravel download normalizes them to `archive.org/download/…` (F05-1), the GRX export does not |
| non-ASCII path not in the item's listing | 4 (#133553, #133556, #134288, #141280) | wrong file name stored |
| internal space, not in the item's listing | 3 (#126252, #240955, #158763) | #158763 also truncated (malformed `%`) |

## 4. All 144 records

Values longer than 160 characters are truncated (total byte length given). Invisible characters are written `⟦U+XXXX⟧`.

| Material | Series | Media | Original value | Classification | Recommended editorial action |
|---|---|---|---|---|---|
| 486 | 43 | audio | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 10663 | 900 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 10664 | 900 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 11077 | 925 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 11081 | 925 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 17104 | 1319 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 19588 | 1490 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 28090 | 2229 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 37814 | 2708 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 37815 | 2734 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 44741 | 658 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 51641 | 2869 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 62884 | 4378 | audio | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 64515 | 4434 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 69014 | 2369 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 70186 | 4032 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 134419 | 8449 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 137675 | 8694 | audio | *(whitespace only: 1 characters)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 179374 | 10634 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 179869 | 7706 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 194449 | 11364 | audio | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 232971 | 13404 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 256917 | 15333 | video | *(empty)* | empty | manual lookup of the source; consider hiding the material if none exists |
| 2616 | 253 | video | ......... | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 13298 | 966 | video | لمن العزة | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 14054 | 1108 | video |  الحديث الاول "من عمل عملا اشرك .. | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 14821 | 1151 | video | 18ramadan 1.21 MB  | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 60416 | 1828 | video | Unit 6 & 7 Cookstown Square , Cookstown Industrial Estate, Dublin 24, Ireland. | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 108874 | 658 | video | /download/way2allah-islamoma-1945/kefaea-20-4-2015_PocketPcVga_x264 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 129480 | 8207 | audio | 5 http://ia601503.us.archive.org/8/items/1112017_20170114/11-1-2017.mp3 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 132588 | 8362 | video | high 23:09 4 almgls 57 fe alt3lek 3le read alsalhen bab almgahda 5a.d.3mr almkbl med 24:07 5 almgls 58 fe alt3lek 3le read alsalhen bab almgahda6a.d.3mr almkbl … *(402 bytes in total)* | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 148453 | 7644 | video | 15__sbl_alsbat_3le_al3bada_5_alkhshw3_fe_alslaa_3__18_3_2014 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 148454 | 7644 | video | 16__sbl_alsbat_3le_al3bada_5_alkhshw3_fe_alslaa_4__25_3_2014 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 148461 | 7644 | video | 5-_sbl_alsbat_3le_al3bada_3_alshwk_ele_algna_3_lfdela_alshekh_th_hsen_e3kwb_10_12_2013 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 148465 | 7644 | video | 9-_sbl_alsbat_3le_al3bada_4_rda_ballh_2_lfdela_alshekh_th_hsen_e3kwb_14_1_2014 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 151186 | 9323 | video | almgls_altas3_wal3shrwn_mn_shrh_mnhg_alsalken_med.mp4 download | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 151961 | 9298 | video | .https://archive.org/download/way2allah-islamoma-3079/almhadra_15_-_allgha_al3rbea_-_almstwe_alsals_2_-_d._sleman_al3ewne_-_brnamg_akademea_zad_med_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 159475 | 9197 | video | .mp4https://archive.org/download/media-way2Allah-57528/drws_3sr_algm3a__24_____fdl_alwdwa__llshekh_mstfe_al3dwe_tarekh_22_2_2019_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 159602 | 8703 | video | 6https://archive.org/download/way2allah-islamoma-3227/7etona-21-11-2019_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 164732 | 9274 | video | أتأذنى لي؟! | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 167049 | 10117 | video | تفسير جزء تبارك (٥) | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 171517 | 10326 | video | gabr_bn_3bd_allh .._ wdrws_mn_almhna__lkaa_khas__alshekh_khere_fhme_fe_deafa_ahmd_alfwle__6-4-2020_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 188936 | 11022 | video | Topics     way2allah   الشيخ سعد الشثري   برنامج اسماء الله الحسنى الحلقة 12  رمضان 2021_med.mp4" الشيخ سعد الشثري   برنامج اسماء الله الحسنى الحلقة 13   رمضان … *(4081 bytes in total)* | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 190776 | 11060 | video | alshekh_3aead_alkrne_brnamg_a3lam_al3lmaa_rmdan_2021___alhlka_25___shekh_aleslam_abn_temea_rhmh_allh_3__med | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 206138 | 12027 | audio | الوصية الكبرى لشيخ الإسلام (13) قوله "وكذلك يجب الاقتصاد والاعتدال في أمر الصحابة والقرابة | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 206352 | 12040 | audio | التحفة العراقية (8) قوله "أن أصل الدين في الحقيقة هو الأمور الباطنة من العلوم والأعمال | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 210614 | 12133 | video | 7https://archive.org/download/media-way2allah-58966/sedna_esma3el__lma_kanwa_sgheren__altfla_sara_alkfrawe__02_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 221945 | 12732 | video | أضاء منها كل شئ «32» - السيرة النبوية الشيخ محمد خيرى سلسلة إطلالة سريعة على أعظم سيرة | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 238611 | 12506 | audio | /https://archive.org/download/media-way2allah-_390/enh_alkran%2C_%D9%A2%D9%A6_-_mgals_aladb_almfrd_d._ahmd_3bd_almn3m.mp3 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 242570 | 13501 | video | maza_f3lt_zwga_harwn_alrshed_fe_mka_wmstmr_ele_alan_med.mp4  download | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 244634 | 13944 | audio | /https://archive.org/download/media-way2allah-_672/0080_tfser_abn_kser_002_albkra_0049.mp3 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 246970 | 14044 | video | /https://archive.org/download/media-way2allah-_787/alahades_alm3la_fe_althara_aldrs_1_alshekh_3bdal3zez_altrefe_med.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 250418 | 14278 | audio | موطأ مالك – كتاب الجهاد (10) باب ما جاء في الخيل والمسابقة بينها والنفقة في الغزو - باب إحراز من أسلم من أهل الذمة أرضه  | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 251572 | 14404 | video | /https://archive.org/download/media-way2allah-_1009/shrh_kfaea_almt3bd_llmnzre_13_-_hdes_sb3a_ezlhm_allh_fe_zlh_ewm_la_zl_ela_zlh.._-brnamg_alashbal-_high.mp4 | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 260069 | 14325 | video | تفسير الربانيين ـ سورة الأعراف - 38 - الآيات - 199 - خذ العفو وأمر بالعرف | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 261688 | 15667 | video | brnamg_m3_alshsre___kl_krd_gr_nf3a_fhw_rba___knaa_almgd_1080p_60fps_H264-128kbit_AAC_med.mp4  download | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 275327 | 11731 | video | ١٢٠- مرقاة المفاتيح شرح مشكاة المصابيح « الفتن - أشراط الساعة »أ.د_ عبدالعظيم بن بدوي ١٧ شوال_١٤٤٦هـ | free text (not a URL) | manual lookup; the value is usually a title or pasted page text |
| 108655 | 6900 | video | /1/items/dr.a.sawy_28-3-2015_shar3iya/dr.a.sawy_28-3-2015_shar3iya_med.wmv | archive.org path without host | correct to `https://archive.org/download/dr.a.sawy_28-3-2015_shar3iya/dr.a.sawy_28-3-2015_shar3iya_med.wmv` (verified in the item's file listing) |
| 108659 | 6503 | video | /download/way2allah-islamoma-1927/1kasa2es-1-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1927/1kasa2es-1-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108665 | 6632 | video | /download/way2allah-islamoma-1928/shababek-3-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1928/shababek-3-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108669 | 6658 | video | /download/way2allah-islamoma-1929/1al_qadea-4-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1929/1al_qadea-4-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108678 | 6803 | video | /download/way2allah-islamoma-1930/haqeqat-5-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1930/haqeqat-5-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108679 | 6632 | video | /download/way2allah-islamoma-1930/shababek-5-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1930/shababek-5-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108680 | 6016 | video | /download/way2allah-islamoma-1930/tarekh-5-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1930/tarekh-5-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108696 | 6966 | video | /download/4-islamic-1386/basha2er_alnada_ahmed_abd_alsalam_29_3_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1386/basha2er_alnada_ahmed_abd_alsalam_29_3_2015.mp4` (verified in the item's file listing) |
| 108702 | 6961 | video | /download/4-islamic-1386/basha2er_alnada_hesham_altab3e_30_3_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1386/basha2er_alnada_hesham_altab3e_30_3_2015.mp4` (verified in the item's file listing) |
| 108707 | 6367 | video | /download/way2allah-islamoma-1931/1alelbeat-6-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1931/1alelbeat-6-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108712 | 7697 | video | /download/4-islamic-1387/basha2er_alnada_gamal_abd_abdalrahman_1_4_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1387/basha2er_alnada_gamal_abd_abdalrahman_1_4_2015.mp4` (verified in the item's file listing) |
| 108713 | 5002 | video | /download/way2allah_4-2015/dr.hazem-shoman_ghorfa-sawtiya_6-4-2015_med.wmv | archive.org path without host | correct to `https://archive.org/download/way2allah_4-2015/dr.hazem-shoman_ghorfa-sawtiya_6-4-2015_med.wmv` (verified in the item's file listing) |
| 108714 | 6900 | video | /download/way2allah_4-2015/dr.a.sawy_4-4-2015_shar3iya_med.wmv | archive.org path without host | correct to `https://archive.org/download/way2allah_4-2015/dr.a.sawy_4-4-2015_shar3iya_med.wmv` (verified in the item's file listing) |
| 108734 | 5939 | video | /download/way2allah-islamoma-1934/nozhz-8-4-2015_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1934/nozhz-8-4-2015_x264.mp4` (verified in the item's file listing) |
| 108751 | 5860 | video | /download/4-islamic-1389/khafaqat_mekkia_m_alkorde_9_4_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1389/khafaqat_mekkia_m_alkorde_9_4_2015.mp4` (verified in the item's file listing) |
| 108753 | 6967 | video | /download/4-islamic-1388/dala2el_altawhed_ahmed_abd_alrahman_5_4_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1388/dala2el_altawhed_ahmed_abd_alrahman_5_4_2015.mp4` (verified in the item's file listing) |
| 108755 | 5727 | video | /download/4-islamic-1388/hona_aljana_m_almsry_6_4_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1388/hona_aljana_m_almsry_6_4_2015.mp4` (verified in the item's file listing) |
| 108756 | 7003 | video | /download/4-islamic-1388/kalam_wad7_ahmed_algoheny_5_4_2015.mp4 | archive.org path without host | correct to `https://archive.org/download/4-islamic-1388/kalam_wad7_ahmed_algoheny_5_4_2015.mp4` (verified in the item's file listing) |
| 108760 | 6715 | video | /download/way2allah-islamoma-1935/1rawa2ee-11-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1935/1rawa2ee-11-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108765 | 6632 | video | /download/way2allah-islamoma-1935/shababek-10-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1935/shababek-10-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108773 | 6133 | video | /download/way2allah-islamoma-1936/se7r_al_gana-1-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1936/se7r_al_gana-1-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108777 | 6133 | video | /download/way2allah-islamoma-1936/se7r_al_gana-30-3-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1936/se7r_al_gana-30-3-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108780 | 6744 | video | /download/way2allah-islamoma-1937/al_ba7r-5-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1937/al_ba7r-5-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108782 | 6243 | video | /download/way2allah-islamoma-1937/mobasharon-5-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1937/mobasharon-5-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108783 | 6367 | video | /download/way2allah-islamoma-1938/1al_albaet-14-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1938/1al_albaet-14-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108788 | 658 | video | /download/way2allah-islamoma-1938/kefaea-14-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1938/kefaea-14-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108789 | 6632 | video | /download/way2allah-islamoma-1938/shababek-12-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1938/shababek-12-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108790 | 6805 | video | /download/way2allah-islamoma-1939/1al_rwaebeda-14-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1939/1al_rwaebeda-14-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108791 | 6797 | video | /download/way2allah-islamoma-1939/1eqtarabat-12-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1939/1eqtarabat-12-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108796 | 6016 | video | /download/way2allah-islamoma-1939/1tarek-12-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1939/1tarek-12-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108800 | 6803 | video | /download/way2allah-islamoma-1939/haqeqat-12-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1939/haqeqat-12-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108802 | 6805 | video | /download/way2allah-islamoma-1940/1al_rwaebeda-15-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1940/1al_rwaebeda-15-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108811 | 1804 | video | /download/way2Allah.com1883/itqaan_8_4.wmv | archive.org path without host | correct to `https://archive.org/download/way2Allah.com1883/itqaan_8_4.wmv` (verified in the item's file listing) |
| 108813 | 1011 | video | /download/way2Allah.com1884/laila_7_4.wmv | archive.org path without host | correct to `https://archive.org/download/way2Allah.com1884/laila_7_4.wmv` (verified in the item's file listing) |
| 108814 | 5973 | video | /download/way2Allah.com1884/nojoom_3_4.wmv | archive.org path without host | correct to `https://archive.org/download/way2Allah.com1884/nojoom_3_4.wmv` (verified in the item's file listing) |
| 108815 | 7022 | video | /download/way2Allah.com1884/yaman2_26_3.wmv | archive.org path without host | correct to `https://archive.org/download/way2Allah.com1884/yaman2_26_3.wmv` (verified in the item's file listing) |
| 108817 | 7007 | video | /download/way2Allah.com1885/yofteekom_14_4.wmv | archive.org path without host | correct to `https://archive.org/download/way2Allah.com1885/yofteekom_14_4.wmv` (verified in the item's file listing) |
| 108832 | 6805 | video | /download/way2allah-islamoma-1942/1al_rwebeda-16-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1942/1al_rwebeda-16-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108836 | 6505 | video | /download/way2allah-islamoma-1942/homom-16-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1942/homom-16-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108838 | 6632 | video | /download/way2allah-islamoma-1942/shababek-17-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1942/shababek-17-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108839 | 6715 | video | /download/way2allah-islamoma-1943/1bn_al_qaem-18-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1943/1bn_al_qaem-18-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108844 | 6803 | video | /download/way2allah-islamoma-1943/haqeqat-18-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1943/haqeqat-18-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108852 | 6989 | video | /download/majd_0020/J_monday_14_4.mp4 | archive.org path without host | correct to `https://archive.org/download/majd_0020/J_monday_14_4.mp4` (verified in the item's file listing) |
| 108870 | 5994 | video | /download/way2allah-islamoma-1945/1qesa-20-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1945/1qesa-20-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108873 | 6803 | video | /download/way2allah-islamoma-1945/haqeqat-20-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1945/haqeqat-20-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108875 | 6846 | video | /download/way2allah-islamoma-1946/1elqadea-21-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1946/1elqadea-21-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108877 | 7005 | video | /download/way2allah-islamoma-1946/1waqfa-21-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1946/1waqfa-21-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108886 | 6805 | video | /download/way2allah-islamoma-1947/1elrwaebeda-23-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1947/1elrwaebeda-23-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108887 | 1114 | video | /download/way2allah-islamoma-1947/haza-23-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1947/haza-23-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108897 | 6632 | video | /download/way2allah-islamoma-1948/shababek-24-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1948/shababek-24-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108901 | 1016 | video | /download/majd_0022/J_sa3ada_18_4.wmv | archive.org path without host | correct to `https://archive.org/download/majd_0022/J_sa3ada_18_4.wmv` (verified in the item's file listing) |
| 108913 | 7012 | video | /download/majd_0023/J_ayat_21_4.wmv | archive.org path without host | correct to `https://archive.org/download/majd_0023/J_ayat_21_4.wmv` (verified in the item's file listing) |
| 108931 | 6742 | video | /download/way2allah-islamoma-1949/1ade-22-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1949/1ade-22-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108934 | 6803 | video | /download/way2allah-islamoma-1951/haqeqat-26-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1951/haqeqat-26-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108943 | 6658 | video | /download/way2allah-islamoma-1952/1alqadea-25-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | manual lookup — the file is not in the item's listing |
| 108954 | 6805 | video | /download/way2allah-islamoma-1954/1al_rwebeda-28-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1954/1al_rwebeda-28-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108956 | 3717 | video | /download/way2allah-islamoma-1954/1qesas-28-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1954/1qesas-28-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108961 | 6803 | video | /download/way2allah-islamoma-1955/haqeqat-27-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1955/haqeqat-27-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108962 | 658 | video | /download/way2allah-islamoma-1955/kefaea-27-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1955/kefaea-27-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 108965 | 6661 | video | /download/dr.a.sawy_shar3iya_27-12-2014_Feqh_9_med/dr.a.sawy_shar3iya_27-12-2014_Feqh_9_med.wmv | archive.org path without host | correct to `https://archive.org/download/dr.a.sawy_shar3iya_27-12-2014_Feqh_9_med/dr.a.sawy_shar3iya_27-12-2014_Feqh_9_med.wmv` (verified in the item's file listing) |
| 109004 | 6805 | video | /download/way2allah-islamoma-1956/1rwebeda-29-4-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1956/1rwebeda-29-4-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 109090 | 6658 | video | /download/way2allah-islamoma-1961/1al_qadea-2-5-2015_PocketPcVga_x264.mp4 | archive.org path without host | correct to `https://archive.org/download/way2allah-islamoma-1961/1al_qadea-2-5-2015_PocketPcVga_x264.mp4` (verified in the item's file listing) |
| 116569 | 7588 | video | 17.4M | bare value (file name or size, no path) | manual lookup of the source file |
| 145380 | 8861 | video | ele_mhmwm__kbel_alghrwb_m3_alshekh_3bdalltef_bn_hags_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 147561 | 7813 | video | mwk3a_nhawnd__fth_alftwh__2_-_aeam_allh_-_alshekh_aldktwr_mtwle_albragele_12-9-2018_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 158952 | 9585 | video | 143.2Malfwaead_mn_fth_mka_slsla_alsera_alnbwea_24_lfdela_alshekh_mstfe_al3dwe_med_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 159171 | 9197 | video | 42.8Mdrws_3sr_algm3a__34___alnsean__llshekh_mstfe_al3dwe_tarekh_6_9_2019_med_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 159239 | 8621 | video | ahl_alzkr_2_-_alshekh_aldktwr_mhmd_hsn_3bd_alghfar_22-9-2019_med_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 171465 | 8363 | video | ahl_alzkr_2_alshekh_3adl_al3zaze_1-4-2020_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 171466 | 10326 | video | allh_ltef_b3badh1__lkaa_khas_alshekh_hlme_mwse_fe_deafa_a._mstfe_alazhre_31-3-2020_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 171468 | 10326 | video | ben_alshr3_walwak3__lkaa_khas__alshekh_aldktwr_mtwle_albragele_fe_deafa_ahmd_nsr_1-4-2020_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 171518 | 9964 | video | t3lek_3le_alwsea_alwagba_mgls_almwares__h18_mgals_al3lm_3_d_3laa_3amr_fe_deafa_alhsen_3laa_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 171519 | 10028 | video | tkhte_mrhla_almrahka_h8_bwdwh__alshekh_mhmd_alkrde_fe_deafa_ahmd_nsr_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 185801 | 10912 | video | shrh_mkhtsr_alkhrke__ktab_alhg_96-8__m3ale_alshekh_d.3bdalkrem_alkhder_high.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209496 | 12149 | video | am_almomnen_gwereh_bnt_alhars_llshekh_mhmd_3ed_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209497 | 12149 | video | am_almomnen_hfsh_bnt_alfarwk_3mr_bn_alkhtab_llshekh_easr_alemane_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209700 | 12149 | video | am_almomnen_memwnh_bnt_alhars_llshekh_hsan_3bd_alrhem_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209701 | 12149 | video | am_almomnen_sfeh_bnt_hee_llshekh_ahmd_alnmr_almhde_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209702 | 12149 | video | am_almomnen_swdh_bnt_zm3h_llshekh_sltan_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209704 | 12149 | video | am_almomnen_zenb_bnt_ghsh_llshekh_ahmd_3ed_btarekh_09-12-2021.mp3 | bare value (file name or size, no path) | manual lookup of the source file |
| 209705 | 12149 | video | am_almomnen_zenb_bnt_ghsh_llshekh_ahmd_3ed_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209706 | 12149 | video | am_almomnen_zenb_bnt_khzemh_alhlaleh_llshekh_abrahem_rshad_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 209707 | 12149 | video | amhat_almomnen_waeat_mn_alkran_llshekh_asma3el_hamd_btarekh_09-12-2021_med.mp4 | bare value (file name or size, no path) | manual lookup of the source file |
| 12317 | 937 | video | http://www.archive.orgموقعة قيسارية اجنادين(20-5-2009)مواقف تاريخية /download/video_s44/mwakf10_06.rmvb | malformed host | correct to `https://archive.org/download/video_s44/mwakf10_06.rmvb` (verified) |
| 108977 | 6180 | video | https:https://archive.org/download/4-islamic-1393/azhar_alquran_ashrf_3amr_18_4_2015.mp4 | malformed host | correct to `https://archive.org/download/4-islamic-1393/azhar_alquran_ashrf_3amr_18_4_2015.mp4` (verified) |
| 124918 | 7906 | video | https://archiv_e.org/download/media-way2Allah-3730/hwar_alarwah_h8_zkrallh__aldktwr_3aead_alkrne_walshekh_s3ed_bn_msfr.mp4 | malformed host | manual lookup — corrected URL not found in the item's listing |
| 109020 | 5077 | video | httpshttps://archive.org/download/4-islamic-1394/ahl_alzekr_sh3ban_darwesh_27_4_2015.mp4 | doubled scheme | correct to `https://archive.org/download/4-islamic-1394/ahl_alzekr_sh3ban_darwesh_27_4_2015.mp4` (verified) |

## 5. Final legacy URL-handling parity review (2026-11-28)

**Question:** did any of the 144 links previously work because of legacy URL handling that Laravel did not preserve? **Method:** read-only. Each stored value was run through OLD's live `fix_archive_links()` (a verbatim copy from the root `way2allah_functions.php`, not the outdated `includes/` copy) plus `getit()`'s redirect, Gen 2's `download_khotab()` decision and Laravel's `ArchiveOrgLink::normalize()` plus the streamer's remote check, all on the local `olddb` copy. Production was not examined.

### 5.1 Legacy behaviour (evidence)

| System | Individual download | GRX export | Other handling checked |
|---|---|---|---|
| OLD | `getit()` (`old-project/modules/Khotab/index.php:1350`): `fix_archive_links($link)` → `Header("Location: …")`. Only a value whose 3rd `/`-segment ends in `archive.org` is rewritten, to `http://www.archive.org/download/{2nd-last}/{last}`. Anything else is redirected as stored, so a relative value resolves against `way2allah.com` | `DownSeries()` (`:741`, `:765`) writes `https://way2allah.com/khotab-download-{id}.htm`. The GRX therefore inherited `getit()`'s rewrite | `.htaccess:375` is the only download rule. No `^download/` or `^/{n}/items/` rule, and no physical `download/` or `1/` directory exists. No host prefixing anywhere |
| Gen 2 | `download_khotab()` (`7amlat/khotab/functions.php:957`): `fopen($link,'rb')` on the stored value. No rewrite, prefixing or fallback | `categories/downitems.php`: the stored link, raw | Mirrors are separate explicit links (`op=down_mirror`, `khotab/item.php:33`), never an automatic fallback. No link-prefixing code exists in the tree |
| Laravel | `ArchiveOrgLink::normalize()` → `ProxiedDownloadStreamer`. A value not starting with `http(s)://` is treated as a local path and returns 404 | The stored link (P1–P4 encoding only). Gen 2 parity | Mirrors remain explicit (`khotab-mirror-{id}-{id2}.htm`, `routes/content.php:97`) |

Alternative sources: no other `nuke_islamic_khotab` column holds a URL for these materials (`mobile`, `advfile`, `backup`, `in_storage` are empty or flags). 109 of the 144 have absolute links in `nuke_islamic_mirror`, but no legacy system used them as a fallback. They are shown as mirrors, exactly as Laravel does.

### 5.2 Results

| Category (count) | OLD | Gen 2 | Laravel download | Classification |
|---|---|---|---|---|
| relative archive-style path (62) | redirected as stored → `way2allah.com/download/…` (no rule, no file) | fails | 404 | **Existing data-quality issue** |
| bare value (21), empty (23) | not resolvable | fails | 404 | **Existing data-quality issue** |
| free text (34): 29 | unchanged | fails | 404 | **Existing data-quality issue** |
| free text: #151961, #159475, #159602, #210614 (prefix junk before `https://archive.org/download/…`) | rewritten → archive.org | fails | **works** (normalized) | no regression |
| free text: #129480 (`5 http://ia601503…/items/…`) | rewritten → archive.org | fails | 404 | OLD-only recovery (see 5.3) |
| doubled scheme #109020 | rewritten | fails | **works** (normalized) | no regression |
| malformed host #108977 (`https:https://…`) | rewritten → archive.org | fails | 404 | OLD-only recovery (see 5.3) |
| malformed host #12317 (Arabic text inside the host) | unchanged → invalid redirect | fails | fails | **Existing data-quality issue** |
| malformed host #124918 (`archiv_e.org`) | unchanged → invalid host | fails | fails | **Existing data-quality issue**; the file is also absent from the item listing (possible **external source issue**) |

**Relative paths:** none of the 83 relative or bare values worked in any legacy system. No host prepending, relative-path resolution, rewrite rule, proxy or alternative field existed for them.

### 5.3 OLD-only recoveries (#108977, #129480)

OLD served these two through a side effect of `fix_archive_links()`'s segment parsing, not through deliberate repair. Gen 2, the visitor-parity source, already failed on both, and Laravel matches Gen 2. Classification: **not a migration regression relative to Gen 2**. Relative to OLD it is a lost accidental recovery, which counts as an existing data-quality issue. Both are covered editorially: #108977 is in §1's verified corrections, and #129480's target (`https://archive.org/download/1112017_20170114/11-1-2017.mp3`) is a recommended correction to verify. **No code change is recommended.** Teaching `ArchiveOrgLink::normalize()` to strip leading junk or repeated schemes would widen a shared helper used by 12 call sites (Khotab, Anasheed, Telawah, Variety, player) to recover two records.

### 5.4 Related GRX finding outside the 144 — **approved and implemented as a targeted rule, 2026-11-28** (design report §20)

- **What it is:** 3,362 *valid* links point at retired `ia*.us.archive.org/{n}/items/…` storage nodes (e.g. #2941 answered 500).
- **Who handles them:** OLD's GRX (through `khotab-download-{id}.htm` → `fix_archive_links`) and Laravel's own individual download (F05-1) both send these to `archive.org/download/…`. Gen 2's GRX and Laravel's GRX write them raw.
- **Classification:** Gen 2 parity is preserved, but this is a parity gap relative to OLD and an inconsistency inside Laravel. **Unresolved, pending an owner decision.** Liveness of the 3,362 was sampled, not measured.
- **Smallest correction (if approved):** in `KhotabGrxLink::url()`, apply `ArchiveOrgLink::normalize()` to usable, non-signature-sensitive URLs before P1–P4 encoding.
- **Risk:** normalization changes **84,030** of 260,512 valid GRX links. Most are same-host `http→https` or `/items/→/download/` rewrites on archive.org. That reopens the completed GRX byte-comparison baseline.
- **Alternative not recommended:** OLD's site-URL approach (`https://way2allah.com/khotab-download-{id}.htm`) would route every GetRight download through the Laravel proxy streamer.
- **Tests (if approved):**
  - retired node → `archive.org/download`;
  - `/details/…`, non-archive hosts and signed URLs unchanged;
  - full re-run of the whole-series and category comparison with every change attributed.

### 5.5 Recommendation

The legacy review found no migration regression for the 144. **Close the 144-link subject as an existing data-quality issue**, handled editorially per §1 and §4 ("fix the code, preserve the data": nothing in the code to fix). Keep §5.4 open as a separate owner decision on GRX parity with OLD.

### 5.6 Owner decisions (2026-11-28)

- **The 144 invalid stored links: CLOSED** as an existing data-quality issue outside the current release scope. No stored value was changed, and no correction script was prepared.
- **§5.4: approved in targeted form.** Only the 3,362 links on retired `ia{n}.us.archive.org/{n}/items/…` nodes are rewritten, in the GRX output and in memory only. The other 80,668 links that `normalize()` would change are left untouched. Design report §20.
