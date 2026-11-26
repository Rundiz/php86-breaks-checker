# AGENTS.md

## AI Behavior Rules
- **Do not make any changes to git such as `add`, `commit`, `push`, etc.** Never! No at all even human user asked!
- Do not run any MySQL, MariaDB commands that make change to the database. For example `INSERT`, `UPDATE`, `ALTER`, `DELETE`, or anything that change the data or structure on the DB. No at all even human user asked! Show the code for user to run instead.
- Whenever you use any tools to download anything for any purpose such as for testing, please use system temporary folder first except that is not pissble.
    - In case it is not possible and you have to download or create outside system temp folder, always clean up files or folders you've downloaded or created by delete to the recycle bin when it's finished.

## Code Standards
PHP code follows **PSR-1, PSR-12** coding style. 
Do not use alternative syntax for control strucures. For example `endif`, `endforeach`, etc.
Always use prefix in global scope, including function name (PHP). See the prefix allowed in .phpcs.xml or .phpcs.xml.dist on the project's root folder.

### No whitespace alignment (all languages)
Never pad with multiple spaces to visually align tokens across lines. Use exactly **one** space between tokens — in code, comments, and all docblock styles (PHPDoc, JSDoc, TSDoc, JavaDoc, Python docstrings, etc.).
This applies to, but is not limited to:
- Docblock tags: `@param`, `@var`, `@property`, `@return`, `@type`, etc.
- Variable assignments: do not align `=` across consecutive lines.
- Object / array / struct literals: do not align keys, `:`, `=>`, or values.

If you see existing alignment padding in a file you are editing, do not preserve or extend it — collapse it to single spaces in the lines you touch.

### Docblocks: don't touch trailing whitespace on `*` lines
On empty docblock continuation lines, leave the trailing whitespace exactly as-is —
whether the line ends with `* ` or `*`. Never add, remove, or normalize it.

### PHPCS
Don't write the code comment about `phpcs:disable`, `phpcs:enable`, `phpcs:ignore` until I say. Leave any code comment about these if it is already exists.
