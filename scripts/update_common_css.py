#!/usr/bin/env python3
import subprocess
import os

def run_command(cmd):
    try:
        result = subprocess.run(cmd, shell=True, check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        return result.stdout.strip()
    except subprocess.CalledProcessError as e:
        print(f"Error executing command: {cmd}\nStderr: {e.stderr}")
        return None

def main():
    print("========================================")
    print("Zuluhotel Omega Wiki: PoE Canvas Engine")
    print("========================================")

    full_css_content = """/* Hide section edit buttons globally */
.mw-editsection,
.mw-editsection-visualeditor,
a.mw-editsection-visualeditor,
span.mw-editsection {
    display: none !important;
}

/* ========================================================================
   PATH OF EXILE WIKI ROOT ROOT PALETTE (True Custom Properties Mapping)
   ======================================================================== */
:root {
    color-scheme: dark;
    --default-font: Verdana, Arial, Helvetica, sans-serif;
    --stylized-font: Fontin, Verdana, Arial, Helvetica, sans-serif;
    --monospace-font: "Cascadia Code", "Source Code Pro", monospace;
    
    --content-background-color: #0f0f0f;
    --text-color: #a38d6d;
    --bright-text-color: #dfcf99;
    --subdued-text-color: #5e4f45;
    
    --link-color: #f2c462;
    --link-active-color: #f2dcae;
    --red-link-color: #f25749;
    
    --table-border-color: #1a1812;
    --table-background-color: #14110e;
    --table-background-color-alt: #1a1612;
    --table-header-background-color: #1c1813;
    --horizontal-rule-color: #5e4f45;
}

/* ========================================================================
   VECTOR FRAMEWORK STRIPPING & ALIGNMENT
   ======================================================================== */
html, body {
    height: 100%;
    background-color: #000000 !important;
    background: #000000 !important;
    color: var(--text-color) !important;
    font-family: var(--default-font) !important;
}

#mw-page-base, #mw-head-base, #mw-navigation, .mw-body, #content {
    background-color: var(--content-background-color) !important;
    background: var(--content-background-color) !important;
    border-color: #211F18 !important;
}

#content {
    margin-left: 11em !important;
    padding: 1.5em !important;
    border: 1px solid #2a241c !important;
    color: var(--text-color) !important;
}

#mw-panel {
    background-color: #0a0a0a !important;
    border-right: 1px solid #1a1510 !important;
}
#mw-panel .portal h3, #mw-panel .vector-menu-portal h3 {
    color: var(--bright-text-color) !important;
    font-family: var(--default-font);
}
#mw-panel .portal .body li a, .vector-menu-portal .vector-menu-content li a {
    color: var(--text-color) !important;
}
#mw-panel .portal .body li a:hover, .vector-menu-portal .vector-menu-content li a:hover {
    color: var(--link-color) !important;
    text-decoration: none !important;
}

#mw-panel .portal .body li, 
.vector-menu-portal .vector-menu-content li {
    list-style-image: none !important;
}

/* Realign CategoryTree expansion bullets to elegant static markers */
.CategoryTreeToggle {
    display: inline-block !important;
    width: 12px !important;
    text-align: center !important;
    color: var(--text-color) !important;
    cursor: pointer;
}
.CategoryTreeToggle::after {
    content: "•" !important;
}
.CategoryTreeToggle img,
.CategoryTreeToggle svg,
.CategoryTreeToggle-bullet {
    display: none !important;
}

.vector-menu-tabs, .vector-menu-tabs a, #mw-head .vector-menu-dropdown h3 {
    background-color: #1a1612 !important;
    background-image: none !important;
    border-color: #2a241c !important;
    color: var(--text-color) !important;
}
.vector-menu-tabs .selected a, .vector-menu-tabs .selected a:visited {
    background-color: var(--content-background-color) !important;
    color: var(--bright-text-color) !important;
}

h1, h2, h3, h4, h5, h6, .firstHeading {
    color: var(--bright-text-color) !important;
    font-family: var(--default-font) !important;
    border-bottom: 1px solid var(--horizontal-rule-color);
}

a {
    color: var(--link-color) !important;
    text-decoration: none;
}
a:visited {
    color: #cc9f43 !important;
}
a:hover {
    color: var(--link-active-color) !important;
    text-decoration: underline !important;
}
a.new {
    color: var(--red-link-color) !important;
}

.mw-body h1.firstHeading, 
#firstHeading {
    background: transparent !important;
    background-image: none !important;
    padding-bottom: 5px !important;
    color: var(--bright-text-color) !important;
}

/* ========================================================================
   FIXES & REFINEMENTS: LOGO, SEARCH, FOOTER, BLOCKQUOTE
   ======================================================================== */
.mw-wiki-logo {
    max-width: 135px !important;
    max-height: 135px !important;
    background-size: contain !important;
    background-position: center !important;
    margin: 10px auto !important;
}

#searchInput,
.mw-ui-input,
input.mw-ui-input,
.oo-ui-textInputWidget input {
    color: #ffffff !important;
    background-color: #1c1813 !important;
    border: 1px solid #5e4f45 !important;
}
#searchInput::placeholder,
.mw-ui-input::placeholder {
    color: #8a765d !important;
    opacity: 1;
}

/* Global interceptor for standard magnifying glass icon buttons */
#searchButton, 
.searchButton, 
#mw-searchButton,
.oo-ui-icon-search,
input[type="submit"].searchButton {
    filter: invert(82%) sepia(21%) saturate(985%) hue-rotate(354deg) brightness(97%) contrast(92%) !important;
}

#footer-info-lastmod, 
#footer-info li, 
#footer-places li {
    color: var(--text-color) !important;
    font-size: 0.85em !important;
}

#footer-poweredbyico, 
.mw-footer-logo {
    display: none !important;
    visibility: hidden !important;
}

blockquote {
    background: transparent !important;
    border-left: 3px solid var(--text-color) !important;
    margin: 1.5em 10px !important;
    padding: 0.5em 15px !important;
    color: var(--bright-text-color) !important;
    font-style: italic !important;
}

/* ========================================================================
   DROPDOWNS, TOC, TABLES, AND CATEGORY CARDS
   ======================================================================== */
.vector-menu-dropdown .vector-menu-content,
.vector-menu-dropdown-no-js .vector-menu-content,
select, 
.oo-ui-dropdownWidget-handle {
    background-color: var(--table-background-color) !important;
    background-image: none !important;
    border: 1px solid var(--horizontal-rule-color) !important;
    color: var(--text-color) !important;
}

/* Force filter conversion directly into the structural Vector pseudo element dropdown chevrons */
.vector-menu-dropdown h3::after,
.vector-menu-dropdown-no-js h3::after,
.oo-ui-indicator-down {
    filter: invert(82%) sepia(21%) saturate(985%) hue-rotate(354deg) brightness(97%) contrast(92%) !important;
    opacity: 1 !important;
}

.vector-menu-dropdown .vector-menu-content li a,
.oo-ui-menuOptionWidget {
    color: var(--text-color) !important;
    background-color: transparent !important;
}
.vector-menu-dropdown .vector-menu-content li a:hover,
.oo-ui-menuOptionWidget-highlighted {
    color: var(--link-color) !important;
    background-color: var(--table-header-background-color) !important;
}

.toc, 
#toc,
.mw-toc-toggle {
    background-color: var(--table-background-color) !important;
    border: 1px solid #2a241c !important;
    color: var(--text-color) !important;
    padding: 12px !important;
}
.toctitle h2 {
    color: var(--bright-text-color) !important;
    border-bottom: 1px solid var(--horizontal-rule-color) !important;
}

table,
.wikitable,
.wikitable > tr > th, 
.wikitable > tr > td, 
.wikitable > tbody > tr > th, 
.wikitable > tbody > tr > td,
.jquery-tablesorter th {
    background-color: var(--table-background-color) !important;
    color: var(--text-color) !important;
    border: 1px solid var(--table-border-color) !important;
}

.wikitable > tr > th,
.wikitable > tbody > tr > th,
.jquery-tablesorter th,
.vector-sortable-header,
th {
    background-color: var(--table-header-background-color) !important;
    background-image: none !important;
    color: var(--bright-text-color) !important;
    font-weight: bold !important;
    border: 1px solid var(--table-border-color) !important;
}

.wikitable > tbody > tr:nth-child(even) {
    background-color: var(--table-background-color-alt) !important;
}

#catlinks {
    background-color: var(--table-background-color) !important;
    border: 1px solid #2a241c !important;
    color: var(--text-color) !important;
    margin-top: 2em !important;
    padding: 10px !important;
}
#catlinks a {
    color: var(--link-color) !important;
}

/* ========================================================================
   MAIN PAGE DATABASE PANEL & GENERIC CARD OVERRIDES
   ======================================================================== */
#content div[style*="background"], 
#content .mw-parser-output div[style*="background-image"],
#content .mw-parser-output div[style*="background"] {
    background: var(--table-background-color) !important;
    background-color: var(--table-background-color) !important;
    background-image: none !important;
    border-color: #3a3126 !important;
}

#content div[style*="background"] h1,
#content div[style*="background"] h2,
#content div[style*="background"] h3 {
    color: var(--bright-text-color) !important;
    border-bottom: 1px solid var(--horizontal-rule-color) !important;
    padding-bottom: 0.4em !important;
    margin-bottom: 0.6em !important;
}

#content .mw-parser-output div[style*="border-radius"] {
    background-color: var(--table-background-color) !important;
    background: var(--table-background-color) !important;
    border: 1px solid #3a3126 !important;
}

/* ========================================================================
   PAGE EDITOR, SPECIAL/ADMIN PAGES, LEGENDS, AND ICON FILTERS
   ======================================================================== */
.wikiEditor-ui,
#wpTextbox1,
.editOptions,
#wpSummary,
.mw-editform fieldset,
fieldset,
input[type="text"],
input[type="search"],
.oo-ui-textInputWidget input {
    background-color: #14110e !important;
    background: #14110e !important;
    color: #ffffff !important;
    border: 1px solid #3a3126 !important;
    font-family: var(--default-font) !important;
}

#wpTextbox1 {
    color: #dfcf99 !important;
    padding: 10px !important;
    font-family: var(--monospace-font) !important;
}

#wpSummary {
    color: #ffffff !important;
    background-color: #0a0807 !important;
}
.editOptions {
    border-top: none !important;
    padding: 12px !important;
}

legend {
    color: var(--bright-text-color) !important;
    background-color: var(--table-header-background-color) !important;
    padding: 4px 12px !important;
    border: 1px solid #3a3126 !important;
    font-weight: bold !important;
}

.mw-ui-button {
    background-color: #221d16 !important;
    background-image: none !important;
    color: var(--bright-text-color) !important;
    border: 1px solid #5e4f45 !important;
    text-shadow: none !important;
    box-shadow: none !important;
}
.mw-ui-button:hover {
    background-color: #332b21 !important;
    color: #ffffff !important;
    border-color: var(--link-color) !important;
}
.mw-ui-progressbar .mw-ui-progress-bar {
    background-color: var(--link-color) !important;
}

.mw-editform .editHelp,
.wikiEditor-ui-top,
.wikiEditor-ui-view,
.wikiEditor-ui-controls,
.mw-ext-codeEditor-status,
.templatesUsed,
.hclinks {
    background-color: #0f0f0f !important;
    color: var(--text-color) !important;
    border-color: #2a241c !important;
}

.oo-ui-icon-help,
.oo-ui-icon-info,
.mw-indicators .mw-indicator a,
.oo-ui-iconElement-icon {
    filter: invert(82%) sepia(21%) saturate(985%) hue-rotate(354deg) brightness(97%) contrast(92%) !important;
}

/* ========================================================================
   MASTER OUTLANDS PROFILE CARD ENGINE
   ======================================================================== */
.uo-profile-card {
    max-width: 550px !important;
    margin: 20px auto !important;
    background: var(--table-background-color) !important;
    border: 1px solid #3a3126 !important;
    border-radius: 4px !important;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.8) !important;
    overflow: hidden !important;
    display: block !important;
}

/* STATE HOOK: If the page contains the Uncategorized category tag class, light up the whole card border red */
.page-Category_Uncategorized .uo-profile-card {
    border: 2px solid var(--red-link-color) !important;
    box-shadow: 0 0 12px rgba(242, 87, 73, 0.3) !important;
}

/* Isolate the visual canvas frame */
.uo-profile-card .uo-card-canvas {
    background: transparent !important;
    background-color: transparent !important;
    padding: 25px !important;
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    border-bottom: 1px solid #241e17 !important;
    min-height: 180px !important;
}

/* Strip structural wrapper layers entirely */
.uo-profile-card .tabber__panel,
.uo-profile-card .tabber {
    background: transparent !important;
    background-color: transparent !important;
}

/* Clean transparent resets for standard MediaWiki pre/code tags inside canvas block */
.uo-profile-card .uo-card-canvas pre,
.uo-profile-card .uo-card-canvas code,
.uo-profile-card .tabber__panel pre,
.uo-profile-card .tabber__panel code {
    background: transparent !important;
    background-color: transparent !important;
    border: none !important;
    padding: 0 !important;
    margin: 0 !important;
    box-shadow: none !important;
}

/* Enforce clear rendering on images */
.uo-profile-card .uo-card-canvas img,
.uo-profile-card .tabber__panel img,
.uo-profile-card .tabber img {
    width: auto !important;
    height: auto !important;
    max-width: 100% !important;
    max-height: 250px !important;
    background: transparent !important;
    background-color: transparent !important;
    border: none !important;
    box-shadow: none !important;
    filter: drop-shadow(0 4px 8px rgba(0,0,0,0.85)) !important;
    display: inline-block !important;
    image-rendering: pixelated;
    image-rendering: crisp-edges;
}

.uo-card-title {
    margin: 0 !important;
    padding: 14px !important;
    text-align: center !important;
    background-color: var(--table-header-background-color) !important;
    color: var(--bright-text-color) !important;
    font-size: 1.3em !important;
    font-weight: 700 !important;
    border-bottom: 1px solid #241e17 !important;
}
.uo-section-header {
    background: var(--table-header-background-color) !important;
    color: var(--text-color) !important;
    font-size: 0.85em !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: 1px !important;
    padding: 8px 16px !important;
    border-top: 1px solid #1a1812 !important;
    border-bottom: 1px solid #1a1812 !important;
}
.uo-data-group {
    padding: 4px 0 !important;
    background-color: var(--table-background-color) !important;
}
.uo-data-row {
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    padding: 10px 16px !important;
    background-color: var(--table-background-color) !important;
    border-bottom: 1px solid var(--table-border-color) !important;
}
.uo-data-row:last-child {
    border-bottom: none !important;
}
.uo-label {
    color: var(--text-color) !important;
    font-size: 0.95em !important;
}
.uo-value {
    color: #ffffff !important;
    font-weight: 600 !important;
    font-size: 0.95em !important;
}
.uo-value code {
    background-color: #000000 !important;
    color: #ff7b72 !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-family: monospace !important;
    border: 1px solid var(--table-border-color) !important;
}
.uo-spell-tag-list {
    display: flex !important;
    flex-wrap: wrap !important;
    gap: 6px !important;
    padding: 14px 16px !important;
    background-color: var(--table-background-color) !important;
}
.uo-spell-tag {
    background: #0a0807 !important;
    color: var(--link-color) !important;
    border: 1px solid #3a3126 !important;
    padding: 4px 10px !important;
    border-radius: 4px !important;
    font-size: 0.85em !important;
    font-weight: 600 !important;
}
"""

    local_file = "/tmp/Common_Final.css"
    with open(local_file, "w") as f:
        f.write(full_css_content)

    print("[*] Creating import directories inside container...")
    run_command("sudo docker exec -it zuluhotelomega-wiki mkdir -p /var/www/html/maintenance/wiki_import")

    print("[*] Uploading style matrices to container staging path...")
    run_command(f"sudo docker cp {local_file} zuluhotelomega-wiki:/var/www/html/maintenance/wiki_import/Common.txt")

    print("[*] Overwriting MediaWiki:Common.css page asset...")
    common_exec = (
        "sudo docker exec -u www-data -i zuluhotelomega-wiki bash -c '"
        "php /var/www/html/maintenance/run.php edit.php --user \"Zho catalog installer\" "
        "--summary \"DevOps System Sync: Transferred uncategorized red border handler to complete root card wrapper structure\" "
        "\"MediaWiki:Common.css\" < /var/www/html/maintenance/wiki_import/Common.txt'"
    )
    run_command(common_exec)

    print("[*] Flushing asset caches and clearing background cache structures...")
    run_command('echo "TRUNCATE TABLE objectcache;" | sudo docker exec -u www-data -i zuluhotelomega-wiki php /var/www/html/maintenance/run.php sql.php')
    run_command('sudo docker exec -it zuluhotelomega-wiki rm -rf /var/www/html/cache/*')
    run_command('sudo docker exec -u www-data -it zuluhotelomega-wiki php /var/www/html/maintenance/run.php runJobs.php --maxjobs 500')

    print("[+] Assets fully updated.")
    
    # Final cleanup
    run_command("sudo docker exec -it zuluhotelomega-wiki rm -rf /var/www/html/maintenance/wiki_import")
    if os.path.exists(local_file):
        os.remove(local_file)

if __name__ == "__main__":
    main()
