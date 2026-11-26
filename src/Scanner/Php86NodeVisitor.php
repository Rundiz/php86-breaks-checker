<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\Cast\Object_ as ObjectCast;
use PhpParser\Node\Expr\Cast\String_ as StringCast;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UnionType;
use PhpParser\NodeVisitorAbstract;

/**
 * AST visitor that detects PHP 8.6-only deprecations, removals, and backward-incompatible changes.
 */
class Php86NodeVisitor extends NodeVisitorAbstract
{
    private string $filePath;

    /**
     * @var array<int, string>
     */
    private array $sourceLines;

    /**
     * @var array<int, Finding>
     */
    private array $findings = [];

    private string $currentNamespace = '';

    /**
     * @var array<int, array{name: string, extends: string, implements: array<int, string>, isAbstract: bool}>
     */
    private array $classStack = [];

    /**
     * @var array<int, array{kind: string, finallyDepth: int, varTypes: array<string, string>}>
     */
    private array $scopeStack = [];

    /**
     * @var array<string, bool>
     */
    private array $mbregexMap;

    /**
     * @var array<string, bool>
     */
    private array $newGlobalFunctionsMap;

    /**
     * @var array<string, bool>
     */
    private array $newGlobalClassesMap;

    /**
     * @var array<string, bool>
     */
    private array $deprecatedArrayIteratorMethodsMap;

    /**
     * @var array<string, bool>
     */
    private array $deprecatedSplFileObjectMethodsMap;

    /**
     * @var array<string, int>
     */
    private array $nulByteStrictFunctions;

    /**
     * @var array<string, array<int, string>>
     */
    private array $dateTentativeStaticMethods;

    /**
     * @param string $filePath Absolute path to the file being scanned.
     * @param array<int, string> $sourceLines Lines of the file (0-indexed).
     */
    public function __construct(string $filePath, array $sourceLines)
    {
        $this->filePath = $filePath;
        $this->sourceLines = $sourceLines;
        $this->mbregexMap = array_fill_keys(RuleRegistry::getMbregexFunctions(), true);
        $this->newGlobalFunctionsMap = array_fill_keys(RuleRegistry::getNewGlobalFunctions(), true);
        $this->newGlobalClassesMap = array_fill_keys(RuleRegistry::getNewGlobalClasses(), true);
        $this->deprecatedArrayIteratorMethodsMap = array_fill_keys(
            RuleRegistry::getDeprecatedArrayIteratorMethods(),
            true
        );
        $this->deprecatedSplFileObjectMethodsMap = array_fill_keys(
            RuleRegistry::getDeprecatedSplFileObjectMethods(),
            true
        );
        $this->nulByteStrictFunctions = RuleRegistry::getNulByteStrictFunctions();
        $this->dateTentativeStaticMethods = RuleRegistry::getDateTentativeStaticMethods();
        $this->scopeStack[] = [
            'kind' => 'file',
            'finallyDepth' => 0,
            'varTypes' => [],
        ];
    }

    /**
     * Returns all findings collected for the current file.
     *
     * @return array<int, Finding>
     */
    public function getFindings(): array
    {
        return $this->findings;
    }

    /**
     * {@inheritDoc}
     */
    public function enterNode(Node $node)
    {
        if ($node instanceof Namespace_) {
            $this->currentNamespace = $node->name !== null ? $node->name->toString() : '';
            return null;
        }

        if ($node instanceof Use_) {
            $this->checkUseStatement($node->type, $node->uses);
            return null;
        }

        if ($node instanceof GroupUse) {
            $this->checkUseStatement($node->type, $node->uses);
            return null;
        }

        if ($node instanceof ClassLike) {
            $this->enterClassLike($node);
            return null;
        }

        if ($node instanceof ClassConst) {
            $this->checkClassConst($node);
            return null;
        }

        if ($node instanceof Const_) {
            $this->checkGlobalOrNamespacedConst($node);
            return null;
        }

        if ($node instanceof Function_) {
            $this->checkFunctionDeclaration($node);
            $this->pushScope('function', $node->params);
            return null;
        }

        if ($node instanceof ClassMethod) {
            $this->checkClassMethodDeclaration($node);
            $methodLower = strtolower($node->name->toString());
            $kind = ($methodLower === '__construct' || $methodLower === '__destruct') ? $methodLower : 'method';
            $this->pushScope($kind, $node->params);
            return null;
        }

        if ($node instanceof Closure) {
            $this->pushScope('closure', $node->params);
            return null;
        }

        if ($node instanceof ArrowFunction) {
            $this->pushScope('arrow', $node->params);
            return null;
        }

        if ($node instanceof Finally_) {
            $topIndex = count($this->scopeStack) - 1;
            $this->scopeStack[$topIndex]['finallyDepth']++;
            return null;
        }

        if ($node instanceof Return_) {
            $this->checkReturn($node);
            return null;
        }

        if ($node instanceof Yield_ || $node instanceof YieldFrom) {
            $this->checkYield($node);
            return null;
        }

        if ($node instanceof Assign) {
            $this->handleAssign($node);
            return null;
        }

        if ($node instanceof FuncCall) {
            $this->checkFuncCall($node);
            return null;
        }

        if ($node instanceof MethodCall) {
            $this->checkMethodCall($node);
            return null;
        }

        if ($node instanceof StaticCall) {
            $this->checkStaticCall($node);
            return null;
        }

        if ($node instanceof New_) {
            $this->checkNew($node);
            return null;
        }

        if ($node instanceof ConstFetch) {
            $this->checkConstFetch($node);
            return null;
        }

        if ($node instanceof String_) {
            $this->checkStringLiteral($node);
            return null;
        }

        if ($node instanceof Clone_) {
            $this->checkClone($node);
            return null;
        }

        if ($node instanceof Identical || $node instanceof NotIdentical) {
            $this->checkSessionEncodeFalseComparison($node);
            return null;
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function leaveNode(Node $node)
    {
        if ($node instanceof Finally_) {
            $topIndex = count($this->scopeStack) - 1;
            if ($this->scopeStack[$topIndex]['finallyDepth'] > 0) {
                $this->scopeStack[$topIndex]['finallyDepth']--;
            }
            return null;
        }

        if (
            $node instanceof Function_
            || $node instanceof ClassMethod
            || $node instanceof Closure
            || $node instanceof ArrowFunction
        ) {
            if (count($this->scopeStack) > 1) {
                array_pop($this->scopeStack);
            }
            return null;
        }

        if ($node instanceof ClassLike) {
            array_pop($this->classStack);
            return null;
        }

        return null;
    }

    /**
     * Checks use / group use aliases for "let", "is", and "_" deprecations.
     *
     * @param int $groupType Use_::TYPE_* constant.
     * @param array<int, Node\UseItem> $uses Use items.
     * @return void
     */
    private function checkUseStatement(int $groupType, array $uses): void
    {
        foreach ($uses as $useItem) {
            if ($useItem->alias === null) {
                continue;
            }
            $aliasName = $useItem->alias->toString();
            $aliasLower = strtolower($aliasName);
            $effectiveType = $useItem->type !== Use_::TYPE_UNKNOWN ? $useItem->type : $groupType;

            if ($aliasLower === 'let' || $aliasLower === 'is') {
                $this->addFinding(
                    $useItem->getStartLine(),
                    'core.identifier_let_or_is',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "' . $aliasLower . '" as a use alias is deprecated',
                    'Using "' . $aliasName . '" as an alias in a use declaration is deprecated in PHP 8.6.',
                    'Rename the alias to avoid the reserved future keyword "' . $aliasLower . '".',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $aliasLower . '_as_an_identifier'
                );
            } elseif ($aliasName === '_' && ($effectiveType === Use_::TYPE_NORMAL || $effectiveType === Use_::TYPE_CONSTANT)) {
                $this->addFinding(
                    $useItem->getStartLine(),
                    'core.identifier_underscore',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "_" as a use alias is deprecated',
                    'Using "_" as an alias for a class or constant in a use declaration is deprecated in PHP 8.6.',
                    'Choose a descriptive alias name instead of "_".',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_as_a_constant_and_compile_time_alias'
                );
            }
        }
    }

    /**
     * Inspects class, interface, trait, and enum declarations.
     *
     * @param ClassLike $node Class-like node.
     * @return void
     */
    private function enterClassLike(ClassLike $node): void
    {
        $name = $node->name !== null ? $node->name->toString() : '';
        $nameLower = strtolower($name);
        $extends = '';
        $implements = [];
        $isAbstract = false;

        if ($node instanceof Class_) {
            $isAbstract = $node->isAbstract();
            if ($node->extends !== null) {
                $extends = ltrim(strtolower($this->resolveNameString($node->extends)), '\\');
            }
            foreach ($node->implements as $iface) {
                $implements[] = ltrim(strtolower($this->resolveNameString($iface)), '\\');
            }
        } elseif ($node instanceof Interface_) {
            foreach ($node->extends as $iface) {
                $implements[] = ltrim(strtolower($this->resolveNameString($iface)), '\\');
            }
        } elseif ($node instanceof Enum_) {
            foreach ($node->implements as $iface) {
                $implements[] = ltrim(strtolower($this->resolveNameString($iface)), '\\');
            }
        }

        $this->classStack[] = [
            'name' => $name,
            'extends' => $extends,
            'implements' => $implements,
            'isAbstract' => $isAbstract,
        ];

        if ($name !== '') {
            if ($nameLower === 'let' || $nameLower === 'is') {
                $this->addFinding(
                    $node->getStartLine(),
                    'core.identifier_let_or_is',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "' . $nameLower . '" as a type name is deprecated',
                    'Declaring a class, interface, trait, or enum named "' . $name . '" is deprecated in PHP 8.6.',
                    'Rename "' . $name . '" to a different identifier.',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $nameLower . '_as_an_identifier'
                );
            }

            if ($this->currentNamespace === '' && isset($this->newGlobalClassesMap[$nameLower])) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.new_global_class_conflict',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'Global symbol "' . $name . '" conflicts with new PHP 8.6 built-in class/enum',
                    'PHP 8.6 introduces a built-in global class or enum named "' . $name . '", which will cause a fatal redeclaration error.',
                    'Move "' . $name . '" into a namespace or rename it.',
                    RuleRegistry::URL_UPGRADING
                );
            }
        }

        // Check SessionHandlerInterface implementation missing create_sid() or validateId().
        if (
            $node instanceof Class_
            && !$isAbstract
            && in_array('sessionhandlerinterface', $implements, true)
            && $extends !== 'sessionhandler'
        ) {
            $definedMethods = [];
            foreach ($node->getMethods() as $method) {
                $definedMethods[strtolower($method->name->toString())] = true;
            }
            $missing = [];
            if (!isset($definedMethods['create_sid'])) {
                $missing[] = 'create_sid()';
            }
            if (!isset($definedMethods['validateid'])) {
                $missing[] = 'validateId()';
            }
            if ($missing !== []) {
                $className = $name !== '' ? $name : '(anonymous class)';
                $this->addFinding(
                    $node->getStartLine(),
                    'session.handler_missing_methods',
                    'Session',
                    Finding::SEVERITY_DEPRECATED,
                    'SessionHandlerInterface implementation missing required methods',
                    'Class "' . $className . '" implements SessionHandlerInterface without defining ' . implode(' and ', $missing) . ', which is deprecated in PHP 8.6.',
                    'Implement both create_sid(): string and validateId(string $id): bool on the session handler class.',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_passing_a_sessionhandler_object_to_session_set_save_handler_which_does_not_contain_the_create_sid_and_validateid'
                );
            }
        }
    }

    /**
     * Checks class constants for deprecated "namespace" constant name.
     *
     * @param ClassConst $node Class constant declaration.
     * @return void
     */
    private function checkClassConst(ClassConst $node): void
    {
        foreach ($node->consts as $const) {
            if (strtolower($const->name->toString()) === 'namespace') {
                $this->addFinding(
                    $const->getStartLine(),
                    'core.const_namespace',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "namespace" as a class constant name is deprecated',
                    'Declaring a class constant named "' . $const->name->toString() . '" is deprecated in PHP 8.6.',
                    'Rename the class constant to avoid "namespace".',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_namespace_as_a_class_constant_name'
                );
            }
        }
    }

    /**
     * Checks global or namespaced `const` declarations for "let", "is", and "_".
     *
     * @param Const_ $node Constant declaration statement.
     * @return void
     */
    private function checkGlobalOrNamespacedConst(Const_ $node): void
    {
        foreach ($node->consts as $const) {
            $constName = $const->name->toString();
            $constLower = strtolower($constName);

            if ($constLower === 'let' || $constLower === 'is') {
                $this->addFinding(
                    $const->getStartLine(),
                    'core.identifier_let_or_is',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "' . $constLower . '" as a constant name is deprecated',
                    'Declaring a constant named "' . $constName . '" is deprecated in PHP 8.6.',
                    'Rename the constant "' . $constName . '".',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $constLower . '_as_an_identifier'
                );
            } elseif ($constName === '_') {
                $this->addFinding(
                    $const->getStartLine(),
                    'core.identifier_underscore',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "_" as a constant name is deprecated',
                    'Declaring a constant named "_" is deprecated in PHP 8.6.',
                    'Rename the constant "_" to a descriptive name.',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_as_a_constant_and_compile_time_alias'
                );
            }
        }
    }

    /**
     * Checks standalone function declarations for PHP 8.6 deprecations and global conflicts.
     *
     * @param Function_ $node Function declaration node.
     * @return void
     */
    private function checkFunctionDeclaration(Function_ $node): void
    {
        $funcName = $node->name->toString();
        $funcLower = strtolower($funcName);

        if ($funcLower === 'readonly') {
            $this->addFinding(
                $node->getStartLine(),
                'core.function_named_readonly',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Naming a function "readonly" is deprecated',
                'Declaring a function named "' . $funcName . '" is deprecated in PHP 8.6.',
                'Rename the function to avoid the "readonly" keyword.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_the_possibility_to_name_a_function_readonly'
            );
        } elseif ($funcLower === 'let' || $funcLower === 'is') {
            $this->addFinding(
                $node->getStartLine(),
                'core.identifier_let_or_is',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Using "' . $funcLower . '" as a function name is deprecated',
                'Declaring a function named "' . $funcName . '" is deprecated in PHP 8.6.',
                'Rename the function "' . $funcName . '".',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $funcLower . '_as_an_identifier'
            );
        }

        if ($this->currentNamespace === '' && isset($this->newGlobalFunctionsMap[$funcLower])) {
            $url = $funcLower === 'clamp' ? RuleRegistry::URL_RFC_CLAMP : RuleRegistry::URL_UPGRADING;
            $this->addFinding(
                $node->getStartLine(),
                'standard.new_global_function_conflict',
                'Standard',
                Finding::SEVERITY_BREAKING,
                'Global function "' . $funcName . '()" conflicts with new PHP 8.6 built-in function',
                'PHP 8.6 adds a native global function named "' . $funcName . '()", causing a fatal redeclaration error if declared in the global namespace.',
                'Move "' . $funcName . '()" into a namespace, rename it, or guard it with function_exists().',
                $url
            );
        }
    }

    /**
     * Checks class method declarations for PHP 8.6 deprecations and tentative return types.
     *
     * @param ClassMethod $node Method declaration node.
     * @return void
     */
    private function checkClassMethodDeclaration(ClassMethod $node): void
    {
        $methodName = $node->name->toString();
        $methodLower = strtolower($methodName);

        // __debugInfo(): ?array or array|null is deprecated in PHP 8.6.
        if ($methodLower === '__debuginfo' && $node->returnType !== null) {
            if ($this->isNullableArrayReturnType($node->returnType)) {
                $this->addFinding(
                    $node->getStartLine(),
                    'core.debuginfo_nullable_return',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Nullable return type on __debugInfo() is deprecated',
                    'Declaring a return type of ?array or array|null on __debugInfo() is deprecated in PHP 8.6.',
                    'Change the return type of __debugInfo() to "array" and always return an array.',
                    RuleRegistry::URL_DEPRECATED
                );
            }
        }

        if ($this->classStack === []) {
            return;
        }

        $currentClass = $this->classStack[count($this->classStack) - 1];
        $parentLower = $currentClass['extends'];

        // SessionHandler::validateId() added in PHP 8.6 with tentative bool return type.
        if (
            $parentLower === 'sessionhandler'
            && $methodLower === 'validateid'
            && $node->returnType === null
            && !$this->hasReturnTypeWillChangeAttribute($node)
        ) {
            $this->addFinding(
                $node->getStartLine(),
                'session.handler_validateid_return_type',
                'Session',
                Finding::SEVERITY_DEPRECATED,
                'SessionHandler::validateId() override missing return type',
                'PHP 8.6 adds SessionHandler::validateId() with a tentative bool return type; overriding it without a return type emits a deprecation notice.',
                'Add ": bool" return type to validateId() or add #[\ReturnTypeWillChange].',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }

        // DateTime / DateTimeImmutable / DateTimeZone / DateInterval / DatePeriod tentative static return types.
        if (
            $parentLower !== ''
            && isset($this->dateTentativeStaticMethods[$parentLower])
            && in_array($methodLower, $this->dateTentativeStaticMethods[$parentLower], true)
            && !$this->hasReturnTypeWillChangeAttribute($node)
        ) {
            if ($node->returnType === null || !$this->isCompatibleStaticReturnType($node->returnType)) {
                $this->addFinding(
                    $node->getStartLine(),
                    'date.tentative_static_return_type',
                    'Date',
                    Finding::SEVERITY_DEPRECATED,
                    'Date subclass method "' . $methodName . '()" missing static return type',
                    'In PHP 8.6, ' . $currentClass['extends'] . '::' . $methodName . '() has a tentative "static" return type.',
                    'Update the return type to "static" (or add #[\ReturnTypeWillChange] if supporting older PHP versions).',
                    RuleRegistry::URL_UPGRADING
                );
            }
        }
    }

    /**
     * Checks return statements inside finally blocks and constructors/destructors.
     *
     * @param Return_ $node Return statement node.
     * @return void
     */
    private function checkReturn(Return_ $node): void
    {
        $scope = $this->scopeStack[count($this->scopeStack) - 1];

        if ($scope['finallyDepth'] > 0) {
            $this->addFinding(
                $node->getStartLine(),
                'core.return_in_finally',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Returning from a finally block is deprecated',
                'Using a return statement inside a finally block is deprecated in PHP 8.6 as it silently discards exceptions or overrides try/catch returns.',
                'Move the return statement outside of the finally block.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_returning_from_a_finally_block'
            );
        }

        if (($scope['kind'] === '__construct' || $scope['kind'] === '__destruct') && $node->expr !== null) {
            $this->addFinding(
                $node->getStartLine(),
                'core.construct_destruct_return_value',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Returning a value from ' . $scope['kind'] . '() is deprecated',
                'Returning a value from ' . $scope['kind'] . '() emits a compile-time deprecation notice in PHP 8.6.',
                'Use a bare "return;" statement or remove the return value.',
                RuleRegistry::URL_RFC_CONSTRUCT_RETURN
            );
        }
    }

    /**
     * Checks yield / yield from inside constructors or destructors.
     *
     * @param Node $node Yield_ or YieldFrom node.
     * @return void
     */
    private function checkYield(Node $node): void
    {
        $scope = $this->scopeStack[count($this->scopeStack) - 1];

        if ($scope['kind'] === '__construct' || $scope['kind'] === '__destruct') {
            $this->addFinding(
                $node->getStartLine(),
                'core.construct_destruct_generator',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Making ' . $scope['kind'] . '() a generator is deprecated',
                'Using yield inside ' . $scope['kind'] . '() is deprecated in PHP 8.6.',
                'Remove yield from ' . $scope['kind'] . '() and move generator logic into a dedicated method.',
                RuleRegistry::URL_RFC_CONSTRUCT_RETURN
            );
        }
    }

    /**
     * Tracks local variable types and detects writes to DOM asymmetric-visibility properties.
     *
     * @param Assign $node Assignment expression.
     * @return void
     */
    private function handleAssign(Assign $node): void
    {
        if ($node->var instanceof Variable && is_string($node->var->name)) {
            $inferred = $this->inferExprType($node->expr);
            $topIndex = count($this->scopeStack) - 1;
            if ($inferred !== null) {
                $this->scopeStack[$topIndex]['varTypes'][$node->var->name] = $inferred;
            } else {
                unset($this->scopeStack[$topIndex]['varTypes'][$node->var->name]);
            }
        }

        // Check writes to DOM private(set) properties (DOMNode::$nodeType, DOMDocument::$xmlEncoding, etc.).
        if ($node->var instanceof PropertyFetch && $node->var->name instanceof Identifier) {
            $propName = $node->var->name->toString();
            $domReadonlyProps = [
                'nodeType',
                'xmlEncoding',
                'actualEncoding',
                'encoding',
                'version',
            ];
            if (in_array($propName, $domReadonlyProps, true)) {
                $objType = $this->inferExprType($node->var->var);
                if (
                    $objType !== null
                    && in_array($objType, ['domnode', 'domdocument', 'domentity', 'domelement'], true)
                ) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'dom.readonly_asymmetric_visibility',
                        'DOM',
                        Finding::SEVERITY_BREAKING,
                        'Writing to DOM private(set) property "$' . $propName . '"',
                        'In PHP 8.6, DOM @readonly properties use asymmetric visibility (public private(set)) and writing to them raises a private(set) error.',
                        'Remove external writes to DOM::$' . $propName . ' (or update error handling if catching readonly errors).',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        }
    }

    /**
     * Checks function calls for PHP 8.6 deprecations and breaking changes.
     *
     * @param FuncCall $node Function call node.
     * @return void
     */
    private function checkFuncCall(FuncCall $node): void
    {
        if (!$node->name instanceof Name) {
            return;
        }

        $funcName = $this->resolveFunctionName($node->name);
        $funcLower = strtolower($funcName);
        $args = $this->extractArgs($node->args);

        // 1. Mbregex deprecated functions (all 16).
        if (isset($this->mbregexMap[$funcLower])) {
            $this->addFinding(
                $node->getStartLine(),
                'mbstring.mbregex',
                'Mbstring',
                Finding::SEVERITY_DEPRECATED,
                'mbregex function "' . $funcLower . '()" is deprecated',
                'All mbstring regex functions (Oniguruma) are deprecated in PHP 8.6 because Oniguruma is unmaintained.',
                'Migrate to PCRE functions (preg_match(), preg_replace(), preg_split(), etc.) with the /u UTF-8 modifier.',
                RuleRegistry::URL_RFC_ONIGURUMA
            );
            return;
        }

        // 2. Deprecated type-check & cast aliases.
        $aliasReplacements = [
            'is_double' => 'is_float()',
            'is_long' => 'is_int()',
            'is_integer' => 'is_int()',
            'doubleval' => 'floatval()',
        ];
        if (isset($aliasReplacements[$funcLower])) {
            $this->addFinding(
                $node->getStartLine(),
                'standard.deprecated_aliases',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'Function "' . $funcLower . '()" is deprecated',
                'The alias "' . $funcLower . '()" is deprecated in PHP 8.6.',
                'Replace "' . $funcLower . '()" with ' . $aliasReplacements[$funcLower] . '.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_' . $funcLower
            );
            return;
        }

        // 3. metaphone()
        if ($funcLower === 'metaphone') {
            $this->addFinding(
                $node->getStartLine(),
                'standard.metaphone',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'metaphone() is deprecated',
                'The metaphone() function is deprecated in PHP 8.6.',
                'Use a userland phonetic matching library instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_metaphone_function'
            );
            return;
        }

        // 4. strcoll()
        if ($funcLower === 'strcoll') {
            $this->addFinding(
                $node->getStartLine(),
                'standard.strcoll',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'strcoll() is deprecated',
                'The strcoll() function is deprecated in PHP 8.6.',
                'Use Collator::compare() from the intl extension instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_strcoll'
            );
            return;
        }

        // 5. spl_classes() and spl_object_hash()
        if ($funcLower === 'spl_classes') {
            $this->addFinding(
                $node->getStartLine(),
                'spl.spl_classes',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'spl_classes() is deprecated',
                'The spl_classes() function is deprecated in PHP 8.6.',
                'Use (new ReflectionExtension("SPL"))->getClassNames() instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_spl_classes'
            );
            return;
        }

        if ($funcLower === 'spl_object_hash') {
            $this->addFinding(
                $node->getStartLine(),
                'spl.spl_object_hash',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'spl_object_hash() is deprecated',
                'The spl_object_hash() function is deprecated in PHP 8.6.',
                'Use spl_object_id() instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_spl_object_hash'
            );
            return;
        }

        // 6. MySQLi deprecated functions.
        if ($funcLower === 'mysqli_get_charset') {
            $this->addFinding(
                $node->getStartLine(),
                'mysqli.get_charset',
                'MySQLi',
                Finding::SEVERITY_DEPRECATED,
                'mysqli_get_charset() is deprecated',
                'The mysqli_get_charset() function is deprecated in PHP 8.6 (and its "comment" key was removed and "charsetnr" is now always 0).',
                'Use mysqli_character_set_name() or query the MySQL server directly for charset metadata.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_mysqli_get_charset'
            );
            return;
        }

        if ($funcLower === 'mysqli_stmt_init') {
            $this->addFinding(
                $node->getStartLine(),
                'mysqli.stmt_init',
                'MySQLi',
                Finding::SEVERITY_DEPRECATED,
                'mysqli_stmt_init() is deprecated',
                'The mysqli_stmt_init() function is deprecated in PHP 8.6.',
                'Use mysqli_prepare() or $mysqli->prepare() directly instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_mysqlistmt_init'
            );
            return;
        }

        // 7. define(): 3rd argument, or constant name "let", "is", "_".
        if ($funcLower === 'define') {
            $this->checkDefineCall($node, $args);
            return;
        }

        // 8. class_alias(): 2nd argument named "let" or "is".
        if ($funcLower === 'class_alias') {
            $aliasArg = $this->getArg($args, 1, 'alias');
            if ($aliasArg !== null && $aliasArg->value instanceof String_) {
                $shortName = $this->extractShortName($aliasArg->value->value);
                $shortLower = strtolower($shortName);
                if ($shortLower === 'let' || $shortLower === 'is') {
                    $this->addFinding(
                        $node->getStartLine(),
                        'core.identifier_let_or_is',
                        'Core',
                        Finding::SEVERITY_DEPRECATED,
                        'Using "' . $shortLower . '" as a class_alias() target is deprecated',
                        'Passing "' . $aliasArg->value->value . '" as the alias to class_alias() is deprecated in PHP 8.6.',
                        'Use a different alias name instead of "' . $shortLower . '".',
                        RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $shortLower . '_as_an_identifier'
                    );
                }
            }
            return;
        }

        // 9. is_a() and is_subclass_of() with string 1st arg and $allow_string === false (or omitted).
        if ($funcLower === 'is_a' || $funcLower === 'is_subclass_of') {
            $this->checkIsACall($node, $funcLower, $args);
            return;
        }

        // 10. Passing objects to array_walk, array_walk_recursive, http_build_query, mb_convert_variables, deflate_init, inflate_init.
        $objectParamChecks = [
            'array_walk' => [0, 'array', RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_array_parameter_of_array_walk_and_array_walk_recursive'],
            'array_walk_recursive' => [0, 'array', RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_array_parameter_of_array_walk_and_array_walk_recursive'],
            'http_build_query' => [0, 'data', RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_data_parameter_of_http_build_query'],
            'deflate_init' => [1, 'options', RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_options_parameter_of_deflate_init_and_inflate_init'],
            'inflate_init' => [1, 'options', RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_options_parameter_of_deflate_init_and_inflate_init'],
        ];
        if (isset($objectParamChecks[$funcLower])) {
            [$argIndex, $argName, $url] = $objectParamChecks[$funcLower];
            $targetArg = $this->getArg($args, $argIndex, $argName);
            if ($targetArg !== null && $this->isKnownObjectExpr($targetArg->value)) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.object_param_deprecated',
                    ($funcLower === 'deflate_init' || $funcLower === 'inflate_init') ? 'Zlib' : 'Standard',
                    Finding::SEVERITY_DEPRECATED,
                    'Passing an object to ' . $funcLower . '() is deprecated',
                    'Passing an object for parameter $' . $argName . ' of ' . $funcLower . '() is deprecated in PHP 8.6.',
                    'Convert the object to an array using get_object_vars() before passing it.',
                    $url
                );
            }
        }

        if ($funcLower === 'mb_convert_variables') {
            for ($i = 2; $i < count($args); $i++) {
                if ($this->isKnownObjectExpr($args[$i]->value)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'mbstring.convert_variables_object',
                        'Mbstring',
                        Finding::SEVERITY_DEPRECATED,
                        'Passing an object to mb_convert_variables() is deprecated',
                        'Passing an object for the $vars parameter of mb_convert_variables() is deprecated in PHP 8.6.',
                        'Convert object properties to arrays or strings before calling mb_convert_variables().',
                        RuleRegistry::URL_RFC_DEPRECATIONS . '#passing_objects_for_vars_parameter_of_mb_convert_variables'
                    );
                    break;
                }
            }
        }

        // 11. deflate_init() / inflate_init() non-int literal option values.
        if ($funcLower === 'deflate_init' || $funcLower === 'inflate_init') {
            $this->checkZlibInitOptions($node, $funcLower, $args);
        }

        // 12. unpack() format string with < or > immediately after a format code.
        if ($funcLower === 'unpack') {
            $this->checkUnpackCall($node, $args);
        }

        // 13. setlocale() invalid array arguments.
        if ($funcLower === 'setlocale') {
            $this->checkSetlocaleCall($node, $args);
        }

        // 14. linkinfo('') empty string literal.
        if ($funcLower === 'linkinfo') {
            $pathArg = $this->getArg($args, 0, 'path');
            if ($pathArg !== null && $pathArg->value instanceof String_ && $pathArg->value->value === '') {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.linkinfo_empty_path',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'linkinfo() with empty path now throws ValueError',
                    'Calling linkinfo("") with an empty $path raises a ValueError in PHP 8.6.',
                    'Ensure $path is a non-empty string before calling linkinfo().',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }

        // 15. stream_context_set_default() with error_mode, error_store, or error_handler.
        if ($funcLower === 'stream_context_set_default') {
            $this->checkStreamContextSetDefault($node, $args);
        }

        // 16. Invalid literal flags / ranges (array_filter, array_change_key_case, scandir, pcntl_alarm, pcntl_exec).
        if ($funcLower === 'array_filter') {
            $modeArg = $this->getArg($args, 2, 'mode');
            if ($modeArg !== null) {
                $intVal = $this->extractIntLiteral($modeArg->value);
                if ($intVal !== null && !in_array($intVal, [0, 1, 2], true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.array_filter_invalid_mode',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $mode value for array_filter()',
                        'array_filter() raises a ValueError in PHP 8.6 when an invalid $mode value (' . $intVal . ') is passed.',
                        'Use 0, ARRAY_FILTER_USE_VALUE, ARRAY_FILTER_USE_KEY, or ARRAY_FILTER_USE_BOTH.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'array_change_key_case') {
            $caseArg = $this->getArg($args, 1, 'case');
            if ($caseArg !== null) {
                $intVal = $this->extractIntLiteral($caseArg->value);
                if ($intVal !== null && !in_array($intVal, [0, 1], true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.array_change_key_case_invalid',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $case value for array_change_key_case()',
                        'array_change_key_case() raises a ValueError in PHP 8.6 when an invalid $case value (' . $intVal . ') is passed.',
                        'Use CASE_LOWER or CASE_UPPER.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'scandir') {
            $orderArg = $this->getArg($args, 1, 'sorting_order');
            if ($orderArg !== null) {
                $intVal = $this->extractIntLiteral($orderArg->value);
                if ($intVal !== null && !in_array($intVal, [0, 1, 2], true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.scandir_invalid_sort',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $sorting_order value for scandir()',
                        'scandir() raises a ValueError in PHP 8.6 when an invalid $sorting_order value (' . $intVal . ') is passed.',
                        'Use SCANDIR_SORT_ASCENDING, SCANDIR_SORT_DESCENDING, or SCANDIR_SORT_NONE.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'pcntl_alarm') {
            $secArg = $this->getArg($args, 0, 'seconds');
            if ($secArg !== null) {
                $intVal = $this->extractIntLiteral($secArg->value);
                if ($intVal !== null && $intVal < 0) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'pcntl.alarm_negative',
                        'PCNTL',
                        Finding::SEVERITY_BREAKING,
                        'Negative $seconds passed to pcntl_alarm()',
                        'pcntl_alarm() raises a ValueError in PHP 8.6 if $seconds is less than 0 or greater than UINT_MAX.',
                        'Pass a non-negative integer within UINT_MAX.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'pcntl_exec') {
            $execArgs = $this->getArg($args, 1, 'args');
            if ($execArgs !== null && $execArgs->value instanceof Array_ && $this->isAssociativeArray($execArgs->value)) {
                $this->addFinding(
                    $node->getStartLine(),
                    'pcntl.exec_non_list_args',
                    'PCNTL',
                    Finding::SEVERITY_BREAKING,
                    'Non-list array passed to pcntl_exec()',
                    'pcntl_exec() raises a ValueError in PHP 8.6 if the $args argument is not a list array.',
                    'Ensure $args is a list (0-indexed sequential array), e.g. using array_values().',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        } elseif ($funcLower === 'serialize') {
            $valArg = $this->getArg($args, 0, 'value');
            if ($valArg !== null && $this->inferExprType($valArg->value) === 'ziparchive') {
                $this->addFinding(
                    $node->getStartLine(),
                    'zip.serialize_ziparchive',
                    'Zip',
                    Finding::SEVERITY_BREAKING,
                    'Serializing a ZipArchive instance throws Exception',
                    'In PHP 8.6, serializing or unserializing a ZipArchive instance throws an Exception.',
                    'Use ZipArchive::closeString() and ZipArchive::openString() or avoid serializing ZipArchive directly.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }

        // 17. Functions that now throw ValueError on NUL bytes in string literals.
        if (isset($this->nulByteStrictFunctions[$funcLower])) {
            $argIdx = $this->nulByteStrictFunctions[$funcLower];
            if (isset($args[$argIdx]) && $args[$argIdx]->value instanceof String_) {
                if (str_contains($args[$argIdx]->value->value, "\0")) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.nul_byte_value_error',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'NUL byte in argument to ' . $funcLower . '() throws ValueError',
                        'In PHP 8.6, ' . $funcLower . '() throws a ValueError when its string argument contains NUL bytes.',
                        'Remove NUL bytes from the argument passed to ' . $funcLower . '().',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        }
    }

    /**
     * Checks method calls on objects for PHP 8.6 deprecations and breaking changes.
     *
     * @param MethodCall $node Method call node.
     * @return void
     */
    private function checkMethodCall(MethodCall $node): void
    {
        if (!$node->name instanceof Identifier) {
            return;
        }

        $methodName = $node->name->toString();
        $methodLower = strtolower($methodName);
        $args = $this->extractArgs($node->args);
        $receiverType = $this->inferExprType($node->var);

        // MySQLi::stmt_init() and MySQLi::get_charset()
        if ($methodLower === 'stmt_init') {
            if ($receiverType === 'mysqli' || $receiverType === null) {
                $this->addFinding(
                    $node->getStartLine(),
                    'mysqli.stmt_init',
                    'MySQLi',
                    Finding::SEVERITY_DEPRECATED,
                    'mysqli::stmt_init() is deprecated',
                    'The mysqli::stmt_init() method is deprecated in PHP 8.6.',
                    'Use $mysqli->prepare() directly instead.',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_mysqlistmt_init'
                );
            }
            return;
        }

        if ($methodLower === 'get_charset' && $receiverType === 'mysqli') {
            $this->addFinding(
                $node->getStartLine(),
                'mysqli.get_charset',
                'MySQLi',
                Finding::SEVERITY_DEPRECATED,
                'mysqli::get_charset() is deprecated',
                'The mysqli::get_charset() method is deprecated in PHP 8.6.',
                'Use $mysqli->character_set_name() instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_mysqli_get_charset'
            );
            return;
        }

        // ArrayIterator deprecated methods.
        if (
            $receiverType === 'arrayiterator'
            && isset($this->deprecatedArrayIteratorMethodsMap[$methodLower])
        ) {
            $this->addFinding(
                $node->getStartLine(),
                'spl.arrayiterator_deprecated_methods',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'ArrayIterator::' . $methodName . '() is deprecated',
                'Calling ArrayIterator::' . $methodName . '() is deprecated in PHP 8.6.',
                'Use ArrayObject for sorting/flags or native PHP array functions / __serialize() instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_arrayiterator_methods_that_inherit_arrayobject_implementation'
            );
            return;
        }

        // SplFileObject CSV deprecated methods.
        if (
            isset($this->deprecatedSplFileObjectMethodsMap[$methodLower])
            && (
                $receiverType === 'splfileobject'
                || $methodLower === 'setcsvcontrol'
                || $methodLower === 'getcsvcontrol'
            )
        ) {
            $this->addFinding(
                $node->getStartLine(),
                'spl.splfileobject_csv_methods',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'SplFileObject::' . $methodName . '() is deprecated',
                'SplFileObject CSV method "' . $methodName . '()" is deprecated in PHP 8.6.',
                'Use native fgetcsv() / fputcsv() on file stream resources instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_splfileobject_csv_methods'
            );
            return;
        }

        // ZipArchive::extractTo() with non-string literal entries in $files array.
        if ($methodLower === 'extractto' && $receiverType === 'ziparchive') {
            $filesArg = $this->getArg($args, 1, 'files');
            if ($filesArg !== null && $filesArg->value instanceof Array_) {
                foreach ($filesArg->value->items as $item) {
                    if ($item instanceof ArrayItem && ($item->value instanceof Int_ || $item->value instanceof Float_)) {
                        $this->addFinding(
                            $node->getStartLine(),
                            'zip.extractto_non_string',
                            'Zip',
                            Finding::SEVERITY_BREAKING,
                            'Non-string entry in ZipArchive::extractTo() $files array',
                            'ZipArchive::extractTo() raises a TypeError in PHP 8.6 if any entry in $files is not a string.',
                            'Cast all entries in the $files array to string.',
                            RuleRegistry::URL_INCOMPATIBLE
                        );
                        break;
                    }
                }
            }
            return;
        }

        // Phar::addEmptyDir('/.phar')
        if ($methodLower === 'addemptydir') {
            $dirArg = $this->getArg($args, 0, 'directory');
            if ($dirArg !== null && $dirArg->value instanceof String_ && $dirArg->value->value === '/.phar') {
                $this->addFinding(
                    $node->getStartLine(),
                    'phar.addemptydir_slash_phar',
                    'Phar',
                    Finding::SEVERITY_BREAKING,
                    'Phar::addEmptyDir("/.phar") now throws BadMethodCallException',
                    'In PHP 8.6, Phar::addEmptyDir() rejects "/.phar" paths with a BadMethodCallException.',
                    'Avoid creating the reserved magic ".phar" directory.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
            return;
        }

        // IntlBreakIterator::getPartsIterator() $type parameter changed from string to int.
        if ($methodLower === 'getpartsiterator') {
            $typeArg = $this->getArg($args, 0, 'type');
            if ($typeArg !== null && $typeArg->value instanceof String_) {
                $this->addFinding(
                    $node->getStartLine(),
                    'intl.getpartsiterator_string_arg',
                    'Intl',
                    Finding::SEVERITY_BREAKING,
                    'IntlBreakIterator::getPartsIterator() now expects int $type',
                    'In PHP 8.6, the $type parameter of IntlBreakIterator::getPartsIterator() changed from string to int.',
                    'Pass an integer constant such as IntlPartsIterator::KEY_SEQUENTIAL instead of a string.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Checks static calls (e.g. parent::fgetcsv() inside SplFileObject/ArrayIterator subclasses).
     *
     * @param StaticCall $node Static call node.
     * @return void
     */
    private function checkStaticCall(StaticCall $node): void
    {
        if (!$node->class instanceof Name || !$node->name instanceof Identifier) {
            return;
        }

        $classLower = ltrim(strtolower($this->resolveNameString($node->class)), '\\');
        $methodName = $node->name->toString();
        $methodLower = strtolower($methodName);

        if ($classLower === 'parent' && $this->classStack !== []) {
            $classLower = $this->classStack[count($this->classStack) - 1]['extends'];
        }

        if ($classLower === 'arrayiterator' && isset($this->deprecatedArrayIteratorMethodsMap[$methodLower])) {
            $this->addFinding(
                $node->getStartLine(),
                'spl.arrayiterator_deprecated_methods',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'ArrayIterator::' . $methodName . '() is deprecated',
                'Calling ArrayIterator::' . $methodName . '() is deprecated in PHP 8.6.',
                'Refactor to avoid deprecated ArrayIterator methods.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_arrayiterator_methods_that_inherit_arrayobject_implementation'
            );
        } elseif ($classLower === 'splfileobject' && isset($this->deprecatedSplFileObjectMethodsMap[$methodLower])) {
            $this->addFinding(
                $node->getStartLine(),
                'spl.splfileobject_csv_methods',
                'SPL',
                Finding::SEVERITY_DEPRECATED,
                'SplFileObject::' . $methodName . '() is deprecated',
                'Calling SplFileObject::' . $methodName . '() is deprecated in PHP 8.6.',
                'Use native fgetcsv() / fputcsv() on file streams instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_splfileobject_csv_methods'
            );
        }
    }

    /**
     * Checks object instantiations (`new ...`) for PHP 8.6 deprecations and breaking changes.
     *
     * @param New_ $node New expression node.
     * @return void
     */
    private function checkNew(New_ $node): void
    {
        if (!$node->class instanceof Name) {
            return;
        }

        $classLower = ltrim(strtolower($this->resolveNameString($node->class)), '\\');
        $args = $this->extractArgs($node->args);

        // new mysqli_stmt($conn) without $query parameter is deprecated in PHP 8.6.
        if ($classLower === 'mysqli_stmt') {
            $queryArg = $this->getArg($args, 1, 'query');
            if ($queryArg === null) {
                $this->addFinding(
                    $node->getStartLine(),
                    'mysqli.stmt_construct_no_query',
                    'MySQLi',
                    Finding::SEVERITY_DEPRECATED,
                    'new mysqli_stmt() without $query parameter is deprecated',
                    'Calling mysqli_stmt::__construct() without providing the $query parameter is deprecated in PHP 8.6.',
                    'Pass the SQL $query string as the second argument or use $mysqli->prepare($query).',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_mysqlistmt_init'
                );
            }
            return;
        }

        // SoapClient / SoapServer "classmap" option validation.
        if ($classLower === 'soapclient' || $classLower === 'soapserver') {
            $optionsArg = $this->getArg($args, 1, 'options');
            if ($optionsArg !== null && $optionsArg->value instanceof Array_) {
                foreach ($optionsArg->value->items as $item) {
                    if (
                        $item instanceof ArrayItem
                        && $item->key instanceof String_
                        && $item->key->value === 'classmap'
                    ) {
                        if ($item->value instanceof Array_) {
                            foreach ($item->value->items as $mapItem) {
                                if ($mapItem instanceof ArrayItem && ($mapItem->key === null || $mapItem->key instanceof Int_)) {
                                    $this->addFinding(
                                        $node->getStartLine(),
                                        'soap.classmap_int_keys',
                                        'SOAP',
                                        Finding::SEVERITY_BREAKING,
                                        'SOAP "classmap" option contains integer keys',
                                        'In PHP 8.6, SoapClient and SoapServer reject "classmap" arrays containing integer keys with a ValueError.',
                                        'Ensure all keys in the "classmap" array are strings.',
                                        RuleRegistry::URL_INCOMPATIBLE
                                    );
                                    break;
                                }
                            }
                        } elseif (
                            $item->value instanceof String_
                            || $item->value instanceof Int_
                            || $item->value instanceof Float_
                        ) {
                            $this->addFinding(
                                $node->getStartLine(),
                                'soap.classmap_non_array',
                                'SOAP',
                                Finding::SEVERITY_BREAKING,
                                'SOAP "classmap" option must be an array',
                                'In PHP 8.6, SoapClient throws a TypeError for non-array "classmap" options (even when exceptions are disabled).',
                                'Provide an associative array of string keys to class names for "classmap".',
                                RuleRegistry::URL_INCOMPATIBLE
                            );
                        }
                    }
                }
            }
            return;
        }

        // SimpleXMLElement::__construct() with NUL byte literal in $data.
        if ($classLower === 'simplexmlelement') {
            $dataArg = $this->getArg($args, 0, 'data');
            if ($dataArg !== null && $dataArg->value instanceof String_ && str_contains($dataArg->value->value, "\0")) {
                $this->addFinding(
                    $node->getStartLine(),
                    'simplexml.nul_byte_value_error',
                    'SimpleXML',
                    Finding::SEVERITY_BREAKING,
                    'SimpleXMLElement::__construct() with NUL byte throws ValueError',
                    'In PHP 8.6, SimpleXMLElement::__construct() throws a ValueError when $data contains NUL bytes.',
                    'Strip or avoid NUL bytes in the XML string or file path passed to SimpleXMLElement.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Checks constant usages (e.g. SORT_LOCALE_STRING).
     *
     * @param ConstFetch $node Constant fetch node.
     * @return void
     */
    private function checkConstFetch(ConstFetch $node): void
    {
        $constName = ltrim($this->resolveNameString($node->name), '\\');
        if (strtoupper($constName) === 'SORT_LOCALE_STRING') {
            $this->addFinding(
                $node->getStartLine(),
                'standard.sort_locale_string',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'SORT_LOCALE_STRING constant is deprecated',
                'The SORT_LOCALE_STRING flag for sort functions is deprecated in PHP 8.6.',
                'Use Collator::sort(), Collator::asort(), or Collator::sortWithSortKeys() from the intl extension instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_sort_locale_string_flag_for_sort_functions'
            );
        }
    }

    /**
     * Checks string literals for php://filter chains exceeding 16 filters.
     *
     * @param String_ $node String literal node.
     * @return void
     */
    private function checkStringLiteral(String_ $node): void
    {
        $val = $node->value;
        if (stripos($val, 'php://filter/') === false) {
            return;
        }

        // Count filter segments separated by "|" across read=, write=, or filter chain parts before /resource=.
        $beforeResource = preg_split('#/resource=#i', $val, 2)[0];
        $parts = explode('/', $beforeResource);
        $filterCount = 0;

        foreach ($parts as $part) {
            $partLower = strtolower($part);
            if ($partLower === 'php:' || $partLower === '' || $partLower === 'filter') {
                continue;
            }
            if (str_starts_with($partLower, 'read=') || str_starts_with($partLower, 'write=')) {
                $chain = substr($part, strpos($part, '=') + 1);
            } else {
                $chain = $part;
            }
            if ($chain !== '') {
                $filterCount += count(explode('|', $chain));
            }
        }

        if ($filterCount > 16) {
            $this->addFinding(
                $node->getStartLine(),
                'standard.php_filter_chain_limit',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'php://filter URL exceeds 16 chained filters (' . $filterCount . ' found)',
                'Using more than 16 filters in a php://filter URL without configuring "filter.max_filter_count" emits E_DEPRECATED in PHP 8.6.',
                'Use stream_filter_append() or explicitly set the "filter.max_filter_count" stream context option.',
                RuleRegistry::URL_RFC_FILTER_LIMIT
            );
        }
    }

    /**
     * Checks cloning of COM variant objects.
     *
     * @param Clone_ $node Clone expression node.
     * @return void
     */
    private function checkClone(Clone_ $node): void
    {
        $type = $this->inferExprType($node->expr);
        if ($type === 'variant') {
            $this->addFinding(
                $node->getStartLine(),
                'com.clone_variant',
                'COM',
                Finding::SEVERITY_BREAKING,
                'Cloning COM variant objects is no longer allowed',
                'In PHP 8.6, cloning COM variant objects is no longer possible.',
                'Avoid cloning variant objects; create a new variant instance instead.',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }
    }

    /**
     * Checks strict comparisons of session_encode() with false.
     *
     * @param Identical|NotIdentical $node Strict equality/inequality comparison node.
     * @return void
     */
    private function checkSessionEncodeFalseComparison(Node $node): void
    {
        if (!$node instanceof Identical && !$node instanceof NotIdentical) {
            return;
        }

        $isLeftSessionEncode = $this->isSessionEncodeCall($node->left);
        $isRightSessionEncode = $this->isSessionEncodeCall($node->right);
        $isLeftFalse = $this->isBoolLiteral($node->left, false);
        $isRightFalse = $this->isBoolLiteral($node->right, false);

        if (($isLeftSessionEncode && $isRightFalse) || ($isRightSessionEncode && $isLeftFalse)) {
            $this->addFinding(
                $node->getStartLine(),
                'session.encode_false_check',
                'Session',
                Finding::SEVERITY_REVIEW,
                'session_encode() now returns "" instead of false for empty sessions',
                'In PHP 8.6, session_encode() returns an empty string ("") instead of false when the session is empty, and only returns false on encoding errors.',
                'Verify whether your code expects an empty session to return false or "".',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }
    }

    /**
     * Checks define() calls for 3rd argument and reserved constant names.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkDefineCall(FuncCall $node, array $args): void
    {
        if (count($args) >= 3) {
            $this->addFinding(
                $node->getStartLine(),
                'core.define_third_arg',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Passing a 3rd argument to define() is deprecated',
                'Passing the 3rd ($case_insensitive) argument to define() is deprecated in PHP 8.6.',
                'Remove the 3rd argument from define().',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_define_with_case_insensitive_being_specified'
            );
        }

        $nameArg = $this->getArg($args, 0, 'constant_name');
        if ($nameArg !== null && $nameArg->value instanceof String_) {
            $shortName = $this->extractShortName($nameArg->value->value);
            $shortLower = strtolower($shortName);
            if ($shortLower === 'let' || $shortLower === 'is') {
                $this->addFinding(
                    $node->getStartLine(),
                    'core.identifier_let_or_is',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "' . $shortLower . '" as a constant name in define() is deprecated',
                    'Defining a constant named "' . $nameArg->value->value . '" via define() is deprecated in PHP 8.6.',
                    'Rename the constant to avoid "' . $shortLower . '".',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_' . $shortLower . '_as_an_identifier'
                );
            } elseif ($shortName === '_') {
                $this->addFinding(
                    $node->getStartLine(),
                    'core.identifier_underscore',
                    'Core',
                    Finding::SEVERITY_DEPRECATED,
                    'Using "_" as a constant name in define() is deprecated',
                    'Defining a constant named "_" via define() is deprecated in PHP 8.6.',
                    'Rename the constant "_" to a descriptive name.',
                    RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_using_as_a_constant_and_compile_time_alias'
                );
            }
        }
    }

    /**
     * Checks is_a() / is_subclass_of() with string 1st arg when $allow_string is false.
     *
     * @param FuncCall $node Function call node.
     * @param string $funcLower Lowercase function name.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkIsACall(FuncCall $node, string $funcLower, array $args): void
    {
        $firstArg = $this->getArg($args, 0, 'object_or_class');
        if ($firstArg === null || !$this->isKnownStringExpr($firstArg->value)) {
            return;
        }

        $allowStringArg = $this->getArg($args, 2, 'allow_string');
        $isAllowStringFalse = false;
        if ($allowStringArg === null) {
            // Default for is_a() is false; default for is_subclass_of() is true.
            $isAllowStringFalse = ($funcLower === 'is_a');
        } elseif ($this->isBoolLiteral($allowStringArg->value, false)) {
            $isAllowStringFalse = true;
        }

        if ($isAllowStringFalse) {
            $this->addFinding(
                $node->getStartLine(),
                'core.is_a_string_not_allowed',
                'Core',
                Finding::SEVERITY_DEPRECATED,
                'Calling ' . $funcLower . '() with a string when $allow_string is false is deprecated',
                'Passing a string as the first argument to ' . $funcLower . '() when $allow_string is false is deprecated in PHP 8.6.',
                'Pass true as the 3rd ($allow_string) argument if checking a class name string, or check is_object() first.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_' . $funcLower . '_with_string_when_allow_string_is_false'
            );
        }
    }

    /**
     * Checks deflate_init() and inflate_init() option arrays for non-int literal values.
     *
     * @param FuncCall $node Function call node.
     * @param string $funcLower Function name.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkZlibInitOptions(FuncCall $node, string $funcLower, array $args): void
    {
        $optionsArg = $this->getArg($args, 1, 'options');
        if ($optionsArg === null || !$optionsArg->value instanceof Array_) {
            return;
        }

        $intKeys = $funcLower === 'deflate_init'
            ? ['level', 'memory', 'window', 'strategy']
            : ['window'];

        foreach ($optionsArg->value->items as $item) {
            if (!$item instanceof ArrayItem || !$item->key instanceof String_) {
                continue;
            }
            $key = $item->key->value;
            if (!in_array($key, $intKeys, true)) {
                continue;
            }
            if (
                $item->value instanceof String_
                || $item->value instanceof Float_
                || $this->isBoolLiteral($item->value, true)
                || $this->isBoolLiteral($item->value, false)
            ) {
                $this->addFinding(
                    $node->getStartLine(),
                    'zlib.init_non_int_option',
                    'Zlib',
                    Finding::SEVERITY_BREAKING,
                    'Non-int value for "' . $key . '" option in ' . $funcLower . '()',
                    'In PHP 8.6, ' . $funcLower . '() raises a TypeError when the "' . $key . '" option is not of type int.',
                    'Pass an integer value for the "' . $key . '" option.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Checks unpack() format strings for "<" or ">" immediately following a format code.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkUnpackCall(FuncCall $node, array $args): void
    {
        $formatArg = $this->getArg($args, 0, 'format');
        if ($formatArg === null || !$formatArg->value instanceof String_) {
            return;
        }

        $segments = explode('/', $formatArg->value->value);
        foreach ($segments as $segment) {
            // A format code letter immediately followed by < or > (without a repeater digit/star in between)
            // is now parsed as an endianness modifier instead of the first character of the element name.
            if (preg_match('/^([a-zA-Z])([<>])(.+)$/', $segment, $matches) === 1) {
                $code = $matches[1];
                $modifier = $matches[2];
                // Format codes that do NOT accept endianness modifiers (throws ValueError) or where name starts with < or >.
                $validEndianCodes = ['s', 'S', 'l', 'L', 'q', 'Q', 'i', 'I', 'f', 'd'];
                if (!in_array($code, $validEndianCodes, true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.unpack_endianness_modifier',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'unpack() format "' . $segment . '" raises ValueError in PHP 8.6',
                        'PHP 8.6 parses "' . $modifier . '" after format code "' . $code . '" as an endianness modifier, which "' . $code . '" does not accept.',
                        'Insert a repeater before the name (e.g. "' . $code . '1' . $modifier . $matches[3] . '") if "' . $modifier . '" is part of the key name.',
                        RuleRegistry::URL_RFC_UNPACK_ENDIAN
                    );
                } else {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.unpack_endianness_modifier',
                        'Standard',
                        Finding::SEVERITY_REVIEW,
                        'unpack() format "' . $segment . '" changes meaning in PHP 8.6',
                        'PHP 8.6 interprets "' . $modifier . '" after "' . $code . '" as an endianness modifier (key becomes "' . $matches[3] . '" instead of "' . $modifier . $matches[3] . '").',
                        'If "' . $modifier . '" was meant as part of the element name, add a repeater (e.g. "' . $code . '1' . $modifier . $matches[3] . '").',
                        RuleRegistry::URL_RFC_UNPACK_ENDIAN
                    );
                }
            }
        }
    }

    /**
     * Checks setlocale() calls for invalid array argument combinations.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkSetlocaleCall(FuncCall $node, array $args): void
    {
        if (count($args) < 3) {
            return;
        }

        if ($args[1]->value instanceof Array_) {
            $this->addFinding(
                $node->getStartLine(),
                'standard.setlocale_array_extra_args',
                'Standard',
                Finding::SEVERITY_BREAKING,
                'Extra arguments after array $locales in setlocale() throw ArgumentCountError',
                'In PHP 8.6, passing additional locale arguments when $locales is an array throws an ArgumentCountError.',
                'Merge all locale candidates into the single $locales array.',
                RuleRegistry::URL_INCOMPATIBLE
            );
            return;
        }

        for ($i = 2; $i < count($args); $i++) {
            if ($args[$i]->value instanceof Array_) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.setlocale_variadic_array',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'Array passed as variadic argument to setlocale() throws TypeError',
                    'In PHP 8.6, arrays are only accepted for the 2nd ($locales) argument of setlocale(); passing an array later throws a TypeError.',
                    'Pass a single array as the 2nd argument or pass string arguments.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
                return;
            }
        }
    }

    /**
     * Checks stream_context_set_default() for disallowed stream error options.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkStreamContextSetDefault(FuncCall $node, array $args): void
    {
        $optionsArg = $this->getArg($args, 0, 'options');
        if ($optionsArg === null || !$optionsArg->value instanceof Array_) {
            return;
        }

        $disallowed = ['error_mode', 'error_store', 'error_handler'];
        foreach ($optionsArg->value->items as $item) {
            if ($item instanceof ArrayItem && $item->key instanceof String_) {
                if (in_array($item->key->value, $disallowed, true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.stream_context_set_default_error_options',
                        'Streams',
                        Finding::SEVERITY_BREAKING,
                        'stream_context_set_default() rejects "' . $item->key->value . '" option',
                        'In PHP 8.6, stream_context_set_default() throws a ValueError if $options contains error_mode, error_store, or error_handler.',
                        'Configure stream error options on a specific context via stream_context_create() instead.',
                        RuleRegistry::URL_RFC_STREAM_ERRORS
                    );
                    return;
                }
            }
        }
    }

    /**
     * Pushes a new function/method/closure scope onto the scope stack.
     *
     * @param string $kind Scope kind.
     * @param array<int, Node\Param> $params Parameter list.
     * @return void
     */
    private function pushScope(string $kind, array $params): void
    {
        $varTypes = [];
        foreach ($params as $param) {
            if (!$param->var instanceof Variable || !is_string($param->var->name)) {
                continue;
            }
            $typeStr = $this->extractSimpleTypeName($param->type);
            if ($typeStr !== null) {
                $varTypes[$param->var->name] = $typeStr;
            }
        }

        $this->scopeStack[] = [
            'kind' => $kind,
            'finallyDepth' => 0,
            'varTypes' => $varTypes,
        ];
    }

    /**
     * Infers a lowercase class/type name for an expression if statically known.
     *
     * @param Expr $expr Expression node.
     * @return string|null
     */
    private function inferExprType(Expr $expr): ?string
    {
        if ($expr instanceof New_ && $expr->class instanceof Name) {
            return ltrim(strtolower($this->resolveNameString($expr->class)), '\\');
        }

        if ($expr instanceof ObjectCast) {
            return 'stdclass';
        }

        if ($expr instanceof FuncCall && $expr->name instanceof Name) {
            $fn = strtolower($this->resolveFunctionName($expr->name));
            if ($fn === 'mysqli_connect' || $fn === 'mysqli_init') {
                return 'mysqli';
            }
        }

        if ($expr instanceof Variable && is_string($expr->name)) {
            if ($expr->name === 'this' && $this->classStack !== []) {
                $current = $this->classStack[count($this->classStack) - 1];
                if ($current['extends'] !== '') {
                    return $current['extends'];
                }
                return strtolower($current['name']);
            }
            $scope = $this->scopeStack[count($this->scopeStack) - 1];
            if (isset($scope['varTypes'][$expr->name])) {
                return $scope['varTypes'][$expr->name];
            }
        }

        return null;
    }

    /**
     * Determines whether an expression is statically known to evaluate to an object.
     *
     * @param Expr $expr Expression node.
     * @return bool
     */
    private function isKnownObjectExpr(Expr $expr): bool
    {
        if ($expr instanceof New_ || $expr instanceof ObjectCast) {
            return true;
        }

        $type = $this->inferExprType($expr);
        if ($type === null) {
            return false;
        }

        $nonObjectTypes = [
            'array',
            'bool',
            'callable',
            'false',
            'float',
            'int',
            'iterable',
            'mixed',
            'never',
            'null',
            'string',
            'true',
            'void',
        ];

        return !in_array($type, $nonObjectTypes, true);
    }

    /**
     * Determines whether an expression is statically known to evaluate to a string.
     *
     * @param Expr $expr Expression node.
     * @return bool
     */
    private function isKnownStringExpr(Expr $expr): bool
    {
        return $expr instanceof String_
            || $expr instanceof InterpolatedString
            || $expr instanceof Concat
            || $expr instanceof StringCast;
    }

    /**
     * Checks if a return type node is ?array or array|null.
     *
     * @param Node $type Return type node.
     * @return bool
     */
    private function isNullableArrayReturnType(Node $type): bool
    {
        if ($type instanceof NullableType) {
            return $type->type instanceof Identifier && strtolower($type->type->toString()) === 'array';
        }

        if ($type instanceof UnionType) {
            $hasArray = false;
            $hasNull = false;
            foreach ($type->types as $subType) {
                if ($subType instanceof Identifier) {
                    $lower = strtolower($subType->toString());
                    if ($lower === 'array') {
                        $hasArray = true;
                    } elseif ($lower === 'null') {
                        $hasNull = true;
                    }
                }
            }

            return $hasArray && $hasNull && count($type->types) === 2;
        }

        return false;
    }

    /**
     * Checks whether a return type is compatible with tentative "static" (i.e. "static").
     *
     * @param Node $type Return type node.
     * @return bool
     */
    private function isCompatibleStaticReturnType(Node $type): bool
    {
        if ($type instanceof Identifier || $type instanceof Name) {
            return strtolower($type->toString()) === 'static';
        }

        return false;
    }

    /**
     * Checks if a method has the #[\ReturnTypeWillChange] attribute.
     *
     * @param ClassMethod $node Method node.
     * @return bool
     */
    private function hasReturnTypeWillChangeAttribute(ClassMethod $node): bool
    {
        foreach ($node->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $attrName = ltrim(strtolower($this->resolveNameString($attr->name)), '\\');
                if ($attrName === 'returntypewillchange') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Extracts a simple lowercase type name from a parameter type node.
     *
     * @param Node|null $type Type node.
     * @return string|null
     */
    private function extractSimpleTypeName(?Node $type): ?string
    {
        if ($type === null) {
            return null;
        }
        if ($type instanceof NullableType) {
            return $this->extractSimpleTypeName($type->type);
        }
        if ($type instanceof Name) {
            return ltrim(strtolower($this->resolveNameString($type)), '\\');
        }
        if ($type instanceof Identifier) {
            return strtolower($type->toString());
        }
        if ($type instanceof UnionType || $type instanceof IntersectionType) {
            return null;
        }

        return null;
    }

    /**
     * Extracts concrete Arg objects from a call's args array (skipping VariadicPlaceholder).
     *
     * @param array<int, Node> $rawArgs Raw call arguments.
     * @return array<int, Arg>
     */
    private function extractArgs(array $rawArgs): array
    {
        $result = [];
        foreach ($rawArgs as $arg) {
            if ($arg instanceof Arg) {
                $result[] = $arg;
            }
        }

        return $result;
    }

    /**
     * Retrieves an argument by named parameter or 0-based positional index.
     *
     * @param array<int, Arg> $args Arguments list.
     * @param int $position 0-based positional index.
     * @param string $name Parameter name.
     * @return Arg|null
     */
    private function getArg(array $args, int $position, string $name): ?Arg
    {
        foreach ($args as $arg) {
            if ($arg->name !== null && $arg->name->toString() === $name) {
                return $arg;
            }
        }

        if (isset($args[$position]) && $args[$position]->name === null) {
            return $args[$position];
        }

        return null;
    }

    /**
     * Checks whether an expression is a boolean literal matching $expected.
     *
     * @param Expr $expr Expression node.
     * @param bool $expected Expected boolean value.
     * @return bool
     */
    private function isBoolLiteral(Expr $expr, bool $expected): bool
    {
        if (!$expr instanceof ConstFetch) {
            return false;
        }
        $lower = strtolower($expr->name->toString());

        return $expected ? ($lower === 'true') : ($lower === 'false');
    }

    /**
     * Checks whether an expression is a direct call to session_encode().
     *
     * @param Expr $expr Expression node.
     * @return bool
     */
    private function isSessionEncodeCall(Expr $expr): bool
    {
        if (!$expr instanceof FuncCall || !$expr->name instanceof Name) {
            return false;
        }

        return strtolower($this->resolveFunctionName($expr->name)) === 'session_encode';
    }

    /**
     * Extracts an integer literal (including negative literals like -1).
     *
     * @param Expr $expr Expression node.
     * @return int|null
     */
    private function extractIntLiteral(Expr $expr): ?int
    {
        if ($expr instanceof Int_) {
            return $expr->value;
        }
        if ($expr instanceof UnaryMinus && $expr->expr instanceof Int_) {
            return -$expr->expr->value;
        }

        return null;
    }

    /**
     * Checks if an array literal has explicit non-sequential or string keys.
     *
     * @param Array_ $array Array literal node.
     * @return bool
     */
    private function isAssociativeArray(Array_ $array): bool
    {
        $expectedIndex = 0;
        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem) {
                continue;
            }
            if ($item->key === null) {
                $expectedIndex++;
                continue;
            }
            if ($item->key instanceof String_) {
                return true;
            }
            if ($item->key instanceof Int_) {
                if ($item->key->value !== $expectedIndex) {
                    return true;
                }
                $expectedIndex++;
            }
        }

        return false;
    }

    /**
     * Resolves a Name node using NameResolver's resolvedName attribute if available.
     *
     * @param Name $name Name node.
     * @return string
     */
    private function resolveNameString(Name $name): string
    {
        $resolved = $name->getAttribute('resolvedName');
        if ($resolved instanceof Name) {
            return $resolved->toString();
        }

        return $name->toString();
    }

    /**
     * Resolves a function call name (handling global fallback in namespaced code).
     *
     * @param Name $name Function name node.
     * @return string
     */
    private function resolveFunctionName(Name $name): string
    {
        $resolved = $name->getAttribute('resolvedName');
        if ($resolved instanceof Name) {
            $str = ltrim($resolved->toString(), '\\');
            if (str_contains($str, '\\')) {
                // Unqualified calls inside a namespace resolve to NS\func by NameResolver; use original short name for built-in checks.
                if ($name->isUnqualified()) {
                    return $name->toString();
                }
                return $str;
            }
            return $str;
        }

        return ltrim($name->toString(), '\\');
    }

    /**
     * Extracts the short name from a possibly namespaced string (e.g. "Foo\Bar" => "Bar").
     *
     * @param string $fullName Possibly namespaced symbol name.
     * @return string
     */
    private function extractShortName(string $fullName): string
    {
        $trimmed = ltrim($fullName, '\\');
        $lastSlash = strrpos($trimmed, '\\');
        if ($lastSlash === false) {
            return $trimmed;
        }

        return substr($trimmed, $lastSlash + 1);
    }

    /**
     * Adds a Finding with extracted source code snippet.
     *
     * @param int $line 1-based line number.
     * @param string $ruleId Rule ID.
     * @param string $category Category name.
     * @param string $severity Severity constant.
     * @param string $title Short title.
     * @param string $message Detailed message.
     * @param string $suggestion Migration suggestion.
     * @param string $referenceUrl Official reference URL.
     * @return void
     */
    private function addFinding(
        int $line,
        string $ruleId,
        string $category,
        string $severity,
        string $title,
        string $message,
        string $suggestion,
        string $referenceUrl
    ): void {
        $snippet = '';
        if ($line > 0 && isset($this->sourceLines[$line - 1])) {
            $snippet = trim($this->sourceLines[$line - 1]);
        }

        $this->findings[] = new Finding(
            $this->filePath,
            $line,
            $ruleId,
            $category,
            $severity,
            $title,
            $message,
            $suggestion,
            $referenceUrl,
            $snippet
        );
    }
}
