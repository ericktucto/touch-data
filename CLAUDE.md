# touch-data

## Dirección del proyecto
- Paquete de [Touch](https://github.com/ericktucto/touch): DTO con tipos para las rutas, con Valinor, a través de
  `Touch\Http\ArgumentResolver`. No toca el núcleo de Touch: solo usa su API pública (`@api`).
- Lo primero es la legibilidad, tanto de las rutas que lo usan como del código del paquete.
- Objetivo, decisiones y pendientes: `TODO.md`. Al completar una tarea, márcala ahí.

## Comandos
- Todo (lo mismo que exige la CI): `composer check`
- Tests: `composer test` · phpcs: `composer lint:php` · formato: `composer cs:check` / `composer fix:php` · psalm: `composer analyse`
- Publicar versión: `composer release -- vX.Y.Z` (valida, crea el tag anotado y hace push; Packagist se actualiza
  solo desde GitHub). Nunca sin confirmación del usuario.
- php-cs-fixer (PER-CS) es la fuente de verdad del formato; phpcs.xml excluye los sniffs de PSR-12 que lo contradicen.
