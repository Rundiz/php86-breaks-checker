<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Pow as AssignPow;
use PhpParser\Node\Expr\AssignOp\ShiftLeft as AssignShiftLeft;
use PhpParser\Node\Expr\AssignOp\ShiftRight as AssignShiftRight;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BinaryOp\Pow;
use PhpParser\Node\Expr\BinaryOp\ShiftLeft;
use PhpParser\Node\Expr\BinaryOp\ShiftRight;
use PhpParser\Node\Expr\BooleanNot;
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
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\Unset_;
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
     * @var array<string, array{name: string, extends: string, implements: array<int, string>, hasTraits: bool, methods: array<string, bool>}>
     */
    private array $fileClassDefs = [];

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
    private array $deprecatedMbregexIniDirectivesMap;

    /**
     * @var array<string, string>
     */
    private array $deprecatedObjectParamStreamFilters;

    /**
     * @var array<string, bool>
     */
    private array $newGlobalFunctionsMap;

    /**
     * @var array<string, bool>
     */
    private array $newNamespacedFunctionsMap;

    /**
     * @var array<string, bool>
     */
    private array $newGlobalClassesMap;

    /**
     * @var array<string, bool>
     */
    private array $newNamespacedClassesMap;

    /**
     * @var array<string, bool>
     */
    private array $newGlobalConstantsMap;

    /**
     * @var array<int, array<int, string>>
     */
    private array $guardedDefinesStack = [];

    /**
     * @var array<int, array<int, string>>
     */
    private array $elseDefinedGuards = [];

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
     * @var array<string, array{class: string, properties: array<int, string>}>
     */
    private array $readonlyReflectionProperties;

    /**
     * @var array<string, array<int, int>>
     */
    private array $gmpNulByteStrictFunctions;

    /**
     * @var array<string, array{class: string, properties: array<int, string>}>
     */
    private array $domPrivateSetProperties;

    /**
     * @param string $filePath Absolute path to the file being scanned.
     * @param array<int, string> $sourceLines Lines of the file (0-indexed).
     */
    public function __construct(string $filePath, array $sourceLines)
    {
        $this->filePath = $filePath;
        $this->sourceLines = $sourceLines;
        $this->mbregexMap = array_fill_keys(RuleRegistry::getMbregexFunctions(), true);
        $this->deprecatedMbregexIniDirectivesMap = array_fill_keys(
            RuleRegistry::getDeprecatedMbregexIniDirectives(),
            true
        );
        $this->deprecatedObjectParamStreamFilters = RuleRegistry::getDeprecatedObjectParamStreamFilters();
        $this->newGlobalFunctionsMap = array_fill_keys(RuleRegistry::getNewGlobalFunctions(), true);
        $this->newNamespacedFunctionsMap = array_fill_keys(RuleRegistry::getNewNamespacedFunctions(), true);
        $this->newGlobalClassesMap = array_fill_keys(RuleRegistry::getNewGlobalClasses(), true);
        $this->newNamespacedClassesMap = array_fill_keys(RuleRegistry::getNewNamespacedClasses(), true);
        $this->newGlobalConstantsMap = array_fill_keys(RuleRegistry::getNewGlobalConstants(), true);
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
        $this->readonlyReflectionProperties = RuleRegistry::getReadonlyReflectionProperties();
        $this->gmpNulByteStrictFunctions = RuleRegistry::getGmpNulByteStrictFunctions();
        $this->domPrivateSetProperties = RuleRegistry::getDomPrivateSetProperties();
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

        if ($node instanceof If_) {
            $this->guardedDefinesStack[] = $this->extractNegatedDefinedConstants($node->cond);
            if ($node->else !== null) {
                $positiveGuards = $this->extractPositiveDefinedConstants($node->cond);
                if ($positiveGuards !== []) {
                    $this->elseDefinedGuards[spl_object_id($node->else)] = $positiveGuards;
                }
            }
            return null;
        }

        if ($node instanceof Else_) {
            $id = spl_object_id($node);
            $this->guardedDefinesStack[] = $this->elseDefinedGuards[$id] ?? [];
            unset($this->elseDefinedGuards[$id]);
            return null;
        }

        if ($node instanceof BooleanOr || $node instanceof LogicalOr) {
            $this->guardedDefinesStack[] = $this->extractPositiveDefinedConstants($node->left);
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

        if ($node instanceof AssignOp || $node instanceof AssignRef) {
            $this->checkDomPrivateSetPropertyMutation($node->var, $node->getStartLine());
            $this->checkReflectionReadonlyPropertyMutation($node->var, $node->getStartLine(), 'modify');
            if (
                $node instanceof AssignShiftLeft
                || $node instanceof AssignShiftRight
                || $node instanceof AssignPow
            ) {
                $op = $node instanceof AssignShiftLeft ? '<<=' : ($node instanceof AssignShiftRight ? '>>=' : '**=');
                $this->checkGmpOperator($node->var, $node->expr, $op, $node->getStartLine());
            }
            return null;
        }

        if ($node instanceof ShiftLeft || $node instanceof ShiftRight || $node instanceof Pow) {
            $op = $node instanceof ShiftLeft ? '<<' : ($node instanceof ShiftRight ? '>>' : '**');
            $this->checkGmpOperator($node->left, $node->right, $op, $node->getStartLine());
            return null;
        }

        if ($node instanceof ArrayDimFetch) {
            $this->checkArrayDimFetch($node);
            return null;
        }

        if ($node instanceof Unset_) {
            foreach ($node->vars as $var) {
                $this->checkReflectionReadonlyPropertyMutation($var, $node->getStartLine(), 'unset');
            }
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

        if (
            $node instanceof If_
            || $node instanceof Else_
            || $node instanceof BooleanOr
            || $node instanceof LogicalOr
        ) {
            array_pop($this->guardedDefinesStack);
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
            } elseif ($this->currentNamespace !== '') {
                $fqcnLower = strtolower($this->currentNamespace . '\\' . $name);
                if (isset($this->newNamespacedClassesMap[$fqcnLower])) {
                    $fullName = $this->currentNamespace . '\\' . $name;
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.new_namespaced_class_conflict',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Symbol "' . $fullName . '" conflicts with new PHP 8.6 built-in class/interface/enum',
                        'PHP 8.6 introduces a built-in symbol named "' . $fullName . '", which will cause a fatal redeclaration error.',
                        'Rename "' . $fullName . '" or move it to a different namespace.',
                        RuleRegistry::URL_UPGRADING
                    );
                }
            }
        }

        // Record concrete same-file class definitions for call-site checks (e.g. session_set_save_handler()).
        if ($node instanceof Class_ && $name !== '') {
            $definedMethodsForMap = [];
            foreach ($node->getMethods() as $method) {
                $definedMethodsForMap[strtolower($method->name->toString())] = true;
            }
            $fqcnLower = $this->currentNamespace !== ''
                ? strtolower($this->currentNamespace . '\\' . $name)
                : $nameLower;
            $this->fileClassDefs[$fqcnLower] = [
                'name' => $name,
                'extends' => $extends,
                'implements' => $implements,
                'hasTraits' => $node->getTraitUses() !== [],
                'methods' => $definedMethodsForMap,
            ];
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

            if ($this->currentNamespace === '' && isset($this->newGlobalConstantsMap[$constName])) {
                $this->addFinding(
                    $const->getStartLine(),
                    'standard.new_global_constant_conflict',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'Global constant "' . $constName . '" conflicts with new PHP 8.6 built-in constant',
                    'PHP 8.6 defines a built-in global constant named "' . $constName . '", which will conflict with an unguarded global declaration.',
                    'Move "' . $constName . '" into a namespace, rename it, or guard it with if (!defined(\'' . $constName . '\')).',
                    RuleRegistry::URL_UPGRADING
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
        } elseif ($this->currentNamespace !== '') {
            $fqfnLower = strtolower($this->currentNamespace . '\\' . $funcName);
            if (isset($this->newNamespacedFunctionsMap[$fqfnLower])) {
                $fullName = $this->currentNamespace . '\\' . $funcName;
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.new_namespaced_function_conflict',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'Function "' . $fullName . '()" conflicts with new PHP 8.6 built-in function',
                    'PHP 8.6 adds a native built-in function named "' . $fullName . '()", causing a fatal redeclaration error.',
                    'Rename "' . $fullName . '()" or move it to a different namespace.',
                    RuleRegistry::URL_UPGRADING
                );
            }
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

        // SessionHandler subclass overriding open() without calling parent::open().
        if (
            $parentLower === 'sessionhandler'
            && $methodLower === 'open'
            && $node->stmts !== null
            && !$this->stmtsContainParentMethodCall($node->stmts, 'open')
        ) {
            $this->addFinding(
                $node->getStartLine(),
                'session.handler_open_missing_parent_call',
                'Session',
                Finding::SEVERITY_REVIEW,
                'SessionHandler::open() override does not call parent::open()',
                'In PHP 8.6, a SessionHandler subclass overriding open() without calling parent::open() emits a warning when a session ID is validated.',
                'Call parent::open($path, $name) inside open() or implement validateId() directly.',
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

        // Check writes to DOM private(set) properties (legacy DOM @readonly properties).
        $this->checkDomPrivateSetPropertyMutation($node->var, $node->getStartLine());

        // Check writes to Reflection* readonly properties ($name, $class).
        $this->checkReflectionReadonlyPropertyMutation($node->var, $node->getStartLine(), 'modify');
    }

    /**
     * Checks assignments on legacy DOM @readonly properties that became public private(set) in PHP 8.6.
     *
     * @param Expr $var Target expression being modified.
     * @param int $line Source line number.
     * @return void
     */
    private function checkDomPrivateSetPropertyMutation(Expr $var, int $line): void
    {
        if (!$var instanceof PropertyFetch || !$var->name instanceof Identifier) {
            return;
        }

        $propName = $var->name->toString();
        $objType = $this->inferExprType($var->var);
        if ($objType === null || !isset($this->domPrivateSetProperties[$objType])) {
            return;
        }

        $entry = $this->domPrivateSetProperties[$objType];
        if (!in_array($propName, $entry['properties'], true)) {
            return;
        }

        $this->addFinding(
            $line,
            'dom.readonly_asymmetric_visibility',
            'DOM',
            Finding::SEVERITY_BREAKING,
            'Writing to DOM private(set) property "' . $entry['class'] . '::$' . $propName . '"',
            'In PHP 8.6, ' . $entry['class'] . '::$' . $propName . ' uses asymmetric visibility (public private(set)) and writing to it from outside raises a private(set) error.',
            'Remove external writes to ' . $entry['class'] . '::$' . $propName . ' (or update error handling if catching readonly errors).',
            RuleRegistry::URL_INCOMPATIBLE
        );
    }

    /**
     * Checks assignments or unset() on built-in Reflection* readonly properties ($name, $class).
     *
     * @param Expr $var Target expression being modified or unset.
     * @param int $line Source line number.
     * @param string $action Either "modify" or "unset".
     * @return void
     */
    private function checkReflectionReadonlyPropertyMutation(Expr $var, int $line, string $action): void
    {
        if (!$var instanceof PropertyFetch || !$var->name instanceof Identifier) {
            return;
        }

        $propName = $var->name->toString();
        if ($propName !== 'name' && $propName !== 'class') {
            return;
        }

        $objType = $this->inferExprType($var->var);
        if ($objType === null || !isset($this->readonlyReflectionProperties[$objType])) {
            return;
        }

        $entry = $this->readonlyReflectionProperties[$objType];
        if (!in_array($propName, $entry['properties'], true)) {
            return;
        }

        $displayClass = $entry['class'];
        $verb = $action === 'unset' ? 'unset' : 'modify';
        $titleVerb = $action === 'unset' ? 'Cannot unset' : 'Cannot modify';

        $this->addFinding(
            $line,
            'reflection.readonly_property_write',
            'Reflection',
            Finding::SEVERITY_BREAKING,
            $titleVerb . ' readonly property ' . $displayClass . '::$' . $propName,
            'In PHP 8.6, ' . $displayClass . '::$' . $propName . ' is readonly; attempting to ' . $verb . ' it throws an Error.',
            'Treat ' . $displayClass . '::$' . $propName . ' as read-only and remove assignments or unset() calls on it.',
            RuleRegistry::URL_UPGRADING
        );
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

        // 1b. Deprecated mbregex INI directives and strict PHP 8.6 INI value checks.
        if (in_array($funcLower, ['ini_set', 'ini_alter', 'ini_get', 'ini_restore', 'get_cfg_var'], true)) {
            $optionArg = $this->getArg($args, 0, 'option');
            if ($optionArg !== null && $optionArg->value instanceof String_) {
                $iniName = $optionArg->value->value;
                if (isset($this->deprecatedMbregexIniDirectivesMap[$iniName])) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'mbstring.mbregex_ini_directive',
                        'Mbstring',
                        Finding::SEVERITY_DEPRECATED,
                        'INI directive "' . $iniName . '" is deprecated',
                        'The "' . $iniName . '" INI directive is deprecated in PHP 8.6 along with the mbregex (Oniguruma) functions.',
                        'Remove references to "' . $iniName . '" and migrate mbregex usage to PCRE functions.',
                        RuleRegistry::URL_RFC_ONIGURUMA
                    );
                } elseif ($funcLower === 'ini_set' || $funcLower === 'ini_alter') {
                    $valueArg = $this->getArg($args, 1, 'value');
                    if (
                        $valueArg !== null
                        && in_array($iniName, ['session.cookie_path', 'session.cookie_domain', 'session.cache_limiter'], true)
                        && $valueArg->value instanceof String_
                        && str_contains($valueArg->value->value, "\0")
                    ) {
                        $this->addFinding(
                            $node->getStartLine(),
                            'session.ini_nul_byte',
                            'Session',
                            Finding::SEVERITY_BREAKING,
                            'NUL byte in "' . $iniName . '" INI value emits a warning and is ignored',
                            'In PHP 8.6, setting "' . $iniName . '" to a value containing NUL bytes emits a warning and leaves the setting unchanged.',
                            'Remove NUL bytes from the value passed to ' . $funcLower . '("' . $iniName . '", ...).',
                            RuleRegistry::URL_INCOMPATIBLE
                        );
                    } elseif ($valueArg !== null && $iniName === 'mysqli.default_port') {
                        $portVal = $this->extractIntLiteral($valueArg->value);
                        if (
                            $portVal === null
                            && $valueArg->value instanceof String_
                            && preg_match('/^\s*[+-]?\d+\s*$/', $valueArg->value->value) === 1
                        ) {
                            $portVal = (int) trim($valueArg->value->value);
                        }
                        if ($portVal !== null && ($portVal < 0 || $portVal > 65535)) {
                            $this->addFinding(
                                $node->getStartLine(),
                                'mysqli.default_port_out_of_range',
                                'MySQLi',
                                Finding::SEVERITY_BREAKING,
                                'Invalid port value (' . $portVal . ') for mysqli.default_port',
                                'In PHP 8.6, mysqli.default_port validates that the port is between 0 and 65535 inclusive.',
                                'Set mysqli.default_port to an integer between 0 and 65535.',
                                RuleRegistry::URL_UPGRADING
                            );
                        }
                    }
                }
            }
            return;
        }

        // 1c. Dynamic lookup of deprecated constants via constant().
        if ($funcLower === 'constant') {
            $nameArg = $this->getArg($args, 0, 'name');
            if ($nameArg !== null && $nameArg->value instanceof String_) {
                $this->checkDeprecatedConstantName($node->getStartLine(), ltrim($nameArg->value->value, '\\'));
            }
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
            } elseif (
                $funcLower === 'http_build_query'
                && $targetArg !== null
                && $targetArg->value instanceof Array_
                && $this->arrayContainsKnownObject($targetArg->value)
            ) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.http_build_query_nested_object',
                    'Standard',
                    Finding::SEVERITY_DEPRECATED,
                    'Passing nested object inside array to http_build_query() is deprecated',
                    'Interpreting object values inside the $data array passed to http_build_query() as arrays is deprecated in PHP 8.6.',
                    'Convert nested objects to arrays (e.g. using get_object_vars()) before calling http_build_query().',
                    $url
                );
            }
        }

        // 10a. session_set_save_handler() passed an object missing create_sid() or validateId().
        if ($funcLower === 'session_set_save_handler') {
            $this->checkSessionSetSaveHandlerCall($node, $args);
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

        // 10b. Passing objects as $params to bzip2.compress, bzip2.decompress, zlib.deflate, zlib.inflate stream filters.
        if ($funcLower === 'stream_filter_append' || $funcLower === 'stream_filter_prepend') {
            $filterArg = $this->getArg($args, 1, 'filter_name');
            $paramsArg = $this->getArg($args, 3, 'params');
            if (
                $filterArg !== null
                && $filterArg->value instanceof String_
                && $paramsArg !== null
                && $this->isKnownObjectExpr($paramsArg->value)
            ) {
                $filterName = $filterArg->value->value;
                if (isset($this->deprecatedObjectParamStreamFilters[$filterName])) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'streams.filter_object_param_deprecated',
                        $this->deprecatedObjectParamStreamFilters[$filterName],
                        Finding::SEVERITY_DEPRECATED,
                        'Passing an object as $params to "' . $filterName . '" stream filter is deprecated',
                        'Passing an object for the $params argument of ' . $funcLower . '() with the "' . $filterName . '" filter is deprecated in PHP 8.6.',
                        'Pass an array (e.g. using get_object_vars()) or scalar parameter instead of an object.',
                        RuleRegistry::URL_RFC_DEPRECATIONS
                    );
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

        // 16. Invalid literal flags / ranges (array_filter, array_change_key_case, pathinfo, scandir, sleep, usleep, number_format, shmop_open, shm_attach, pcntl_alarm, pcntl_exec).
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
        } elseif ($funcLower === 'pathinfo') {
            $flagsArg = $this->getArg($args, 1, 'flags');
            if ($flagsArg !== null) {
                $intVal = $this->extractIntLiteral($flagsArg->value);
                if ($intVal !== null && (($intVal & ~15) !== 0 || $intVal <= 0)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.pathinfo_invalid_flags',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $flags value for pathinfo()',
                        'pathinfo() raises a ValueError in PHP 8.6 when an invalid $flags value (' . $intVal . ') is passed.',
                        'Use PATHINFO_ALL or a bitwise combination of PATHINFO_DIRNAME, PATHINFO_BASENAME, PATHINFO_EXTENSION, and PATHINFO_FILENAME.',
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
        } elseif ($funcLower === 'sleep') {
            $secArg = $this->getArg($args, 0, 'seconds');
            if ($secArg !== null) {
                $intVal = $this->extractIntLiteral($secArg->value);
                if ($intVal !== null && ($intVal < 0 || $intVal > 4294967295)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.sleep_out_of_range',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Out-of-range $seconds passed to sleep()',
                        'sleep() raises a ValueError in PHP 8.6 when $seconds (' . $intVal . ') is negative or exceeds UINT_MAX (or UINT_MAX / 1000 on Windows).',
                        'Pass a non-negative integer within platform limits.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'usleep') {
            $usecArg = $this->getArg($args, 0, 'microseconds');
            if ($usecArg !== null) {
                $intVal = $this->extractIntLiteral($usecArg->value);
                if ($intVal !== null && ($intVal < 0 || $intVal > 4294967295)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.usleep_out_of_range',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Out-of-range $microseconds passed to usleep()',
                        'usleep() raises a ValueError in PHP 8.6 when $microseconds (' . $intVal . ') is negative or exceeds UINT_MAX.',
                        'Pass a non-negative integer within UINT_MAX.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'number_format') {
            $decArg = $this->getArg($args, 1, 'decimals');
            if ($decArg !== null) {
                $intVal = $this->extractIntLiteral($decArg->value);
                if ($intVal !== null && ($intVal < -2147483648 || $intVal > 2147483647)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.number_format_decimals_range',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'Out-of-range $decimals passed to number_format()',
                        'number_format() raises a ValueError in PHP 8.6 when $decimals (' . $intVal . ') is outside the 32-bit integer range.',
                        'Pass a reasonable integer value for $decimals within the 32-bit integer range.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        } elseif ($funcLower === 'shmop_open' || $funcLower === 'shm_attach') {
            $keyArg = $this->getArg($args, 0, 'key');
            if ($keyArg !== null) {
                $intVal = $this->extractIntLiteral($keyArg->value);
                if ($intVal !== null && ($intVal < -2147483648 || $intVal > 4294967295)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'shm.key_out_of_range',
                        $funcLower === 'shmop_open' ? 'Shmop' : 'Sysvshm',
                        Finding::SEVERITY_BREAKING,
                        'Out-of-range $key passed to ' . $funcLower . '()',
                        $funcLower . '() raises a ValueError in PHP 8.6 when $key (' . $intVal . ') is outside the platform key_t range.',
                        'Pass a valid key_t integer (e.g. generated with ftok()).',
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
                } elseif ($intVal !== null && $intVal > 4294967295) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'pcntl.alarm_out_of_range',
                        'PCNTL',
                        Finding::SEVERITY_BREAKING,
                        'Out-of-range $seconds passed to pcntl_alarm()',
                        'pcntl_alarm() raises a ValueError in PHP 8.6 if $seconds (' . $intVal . ') exceeds UINT_MAX.',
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
        } elseif ($funcLower === 'socket_set_option' || $funcLower === 'socket_setopt') {
            $this->checkSocketSetOptionCall($node, $args);
        } elseif (in_array($funcLower, ['imagesetstyle', 'imagefilter', 'imagecrop', 'imageaffinematrixget'], true)) {
            $this->checkGdCall($node, $funcLower, $args);
        } elseif ($funcLower === 'curl_setopt' || $funcLower === 'curl_setopt_array') {
            $this->checkCurlSetoptCall($node, $funcLower, $args);
        } elseif (in_array($funcLower, ['gmp_fact', 'gmp_pow', 'gmp_binomial', 'gmp_root', 'gmp_rootrem'], true)) {
            $this->checkGmpUnsignedLongFuncCall($node, $funcLower, $args);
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

        // 18. GMP functions that now throw ValueError on NUL bytes in integer string literals.
        if (isset($this->gmpNulByteStrictFunctions[$funcLower])) {
            foreach ($this->gmpNulByteStrictFunctions[$funcLower] as $argIdx) {
                if (isset($args[$argIdx]) && $args[$argIdx]->value instanceof String_) {
                    if (str_contains($args[$argIdx]->value->value, "\0")) {
                        $this->addFinding(
                            $node->getStartLine(),
                            'gmp.nul_byte_value_error',
                            'GMP',
                            Finding::SEVERITY_BREAKING,
                            'NUL byte in GMP integer string passed to ' . $funcLower . '() throws ValueError',
                            'In PHP 8.6, GMP integer string parsing throws a ValueError when a string contains NUL bytes instead of silently truncating it.',
                            'Remove NUL bytes from the string passed to ' . $funcLower . '().',
                            RuleRegistry::URL_INCOMPATIBLE
                        );
                        break;
                    }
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

        // ZipArchive::addGlob() / ZipArchive::addPattern() strict $options types.
        if (($methodLower === 'addglob' || $methodLower === 'addpattern') && $receiverType === 'ziparchive') {
            $this->checkZipAddOptions($node, $methodName, $args);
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

        // Phar::mungServer() called on a Phar instance.
        if ($methodLower === 'mungserver' && $receiverType === 'phar') {
            $this->checkPharMungServer($node->getStartLine(), $args);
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
            return;
        }

        // IntlBreakIterator::getLocale() invalid $type literal (must be Locale::ACTUAL_LOCALE=0 or Locale::VALID_LOCALE=1).
        if (
            $methodLower === 'getlocale'
            && in_array($receiverType, ['intlbreakiterator', 'intlrulebasedbreakiterator', 'intlcodepointbreakiterator'], true)
        ) {
            $typeArg = $this->getArg($args, 0, 'type');
            if ($typeArg !== null) {
                $intVal = $this->extractIntLiteral($typeArg->value);
                if ($intVal !== null && !in_array($intVal, [0, 1], true)) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'intl.breakiterator_getlocale_invalid_type',
                        'Intl',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $type value for IntlBreakIterator::getLocale()',
                        'In PHP 8.6, IntlBreakIterator::getLocale() raises a ValueError when $type (' . $intVal . ') is neither Locale::ACTUAL_LOCALE nor Locale::VALID_LOCALE.',
                        'Pass Locale::ACTUAL_LOCALE or Locale::VALID_LOCALE.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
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
        $args = $this->extractArgs($node->args);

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
        } elseif ($classLower === 'phar' && $methodLower === 'mungserver') {
            $this->checkPharMungServer($node->getStartLine(), $args);
        } elseif ($classLower === 'uconverter' && $methodLower === 'transcode') {
            $this->checkUConverterTranscode($node->getStartLine(), $args);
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
            return;
        }

        // new GMP() with NUL byte literal in $num.
        if ($classLower === 'gmp') {
            $numArg = $this->getArg($args, 0, 'num');
            if ($numArg !== null && $numArg->value instanceof String_ && str_contains($numArg->value->value, "\0")) {
                $this->addFinding(
                    $node->getStartLine(),
                    'gmp.nul_byte_value_error',
                    'GMP',
                    Finding::SEVERITY_BREAKING,
                    'NUL byte in GMP integer string passed to new GMP() throws ValueError',
                    'In PHP 8.6, GMP integer string parsing throws a ValueError when a string contains NUL bytes instead of silently truncating it.',
                    'Remove NUL bytes from the string passed to new GMP().',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Checks constant usages (e.g. SORT_LOCALE_STRING, MB_ONIGURUMA_VERSION).
     *
     * @param ConstFetch $node Constant fetch node.
     * @return void
     */
    private function checkConstFetch(ConstFetch $node): void
    {
        $constName = ltrim($this->resolveNameString($node->name), '\\');
        $this->checkDeprecatedConstantName($node->getStartLine(), $constName);
    }

    /**
     * Reports findings for PHP 8.6 deprecated global constants.
     *
     * @param int $line Source line number.
     * @param string $constName Resolved constant name without leading backslash.
     * @return void
     */
    private function checkDeprecatedConstantName(int $line, string $constName): void
    {
        if (strtoupper($constName) === 'SORT_LOCALE_STRING') {
            $this->addFinding(
                $line,
                'standard.sort_locale_string',
                'Standard',
                Finding::SEVERITY_DEPRECATED,
                'SORT_LOCALE_STRING constant is deprecated',
                'The SORT_LOCALE_STRING flag for sort functions is deprecated in PHP 8.6.',
                'Use Collator::sort(), Collator::asort(), or Collator::sortWithSortKeys() from the intl extension instead.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_sort_locale_string_flag_for_sort_functions'
            );
        } elseif ($constName === 'MB_ONIGURUMA_VERSION') {
            $this->addFinding(
                $line,
                'mbstring.oniguruma_version_constant',
                'Mbstring',
                Finding::SEVERITY_DEPRECATED,
                'MB_ONIGURUMA_VERSION constant is deprecated',
                'The MB_ONIGURUMA_VERSION constant is deprecated in PHP 8.6 along with the mbregex (Oniguruma) functions.',
                'Remove usage of MB_ONIGURUMA_VERSION and migrate mbregex code to PCRE functions with the /u UTF-8 modifier.',
                RuleRegistry::URL_RFC_ONIGURUMA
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

            $definedName = ltrim($nameArg->value->value, '\\');
            if (
                !str_contains($definedName, '\\')
                && isset($this->newGlobalConstantsMap[$definedName])
                && !$this->isConstantDefineGuarded($definedName)
            ) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.new_global_constant_conflict',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'Unguarded define() of "' . $definedName . '" conflicts with new PHP 8.6 built-in constant',
                    'PHP 8.6 introduces a built-in global constant named "' . $definedName . '", so calling define() without a defined() guard will conflict.',
                    'Guard the polyfill with if (!defined(\'' . $definedName . '\')) or remove the redundant define().',
                    RuleRegistry::URL_UPGRADING
                );
            }
        }
    }

    /**
     * Checks whether a constant name is protected by an enclosing defined() guard.
     *
     * @param string $constName Constant name without leading backslash.
     * @return bool
     */
    private function isConstantDefineGuarded(string $constName): bool
    {
        foreach ($this->guardedDefinesStack as $guardedList) {
            if (in_array($constName, $guardedList, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extracts constant names negated via !defined('X') or defined('X') === false in a condition.
     *
     * @param Expr $cond Condition expression.
     * @return array<int, string>
     */
    private function extractNegatedDefinedConstants(Expr $cond): array
    {
        if ($cond instanceof BooleanNot) {
            return $this->extractPositiveDefinedConstants($cond->expr);
        }

        if ($cond instanceof BooleanAnd) {
            return array_values(array_unique(array_merge(
                $this->extractNegatedDefinedConstants($cond->left),
                $this->extractNegatedDefinedConstants($cond->right)
            )));
        }

        if ($cond instanceof Identical || $cond instanceof Equal) {
            if ($this->isBoolLiteral($cond->left, false)) {
                return $this->extractPositiveDefinedConstants($cond->right);
            }
            if ($this->isBoolLiteral($cond->right, false)) {
                return $this->extractPositiveDefinedConstants($cond->left);
            }
        }

        return [];
    }

    /**
     * Extracts constant names checked via defined('X') in an expression.
     *
     * @param Expr $expr Expression node.
     * @return array<int, string>
     */
    private function extractPositiveDefinedConstants(Expr $expr): array
    {
        if (
            $expr instanceof FuncCall
            && $expr->name instanceof Name
            && strtolower($this->resolveFunctionName($expr->name)) === 'defined'
        ) {
            $callArgs = $this->extractArgs($expr->args);
            $nameArg = $this->getArg($callArgs, 0, 'constant_name');
            if ($nameArg !== null && $nameArg->value instanceof String_) {
                return [ltrim($nameArg->value->value, '\\')];
            }
        }

        return [];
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
        // Check NUL bytes inside array literal $locales (arg 1) and variadic string arguments (arg 2+).
        if (isset($args[1]) && $args[1]->value instanceof Array_) {
            foreach ($args[1]->value->items as $item) {
                if ($item instanceof ArrayItem && $item->value instanceof String_ && str_contains($item->value->value, "\0")) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'standard.nul_byte_value_error',
                        'Standard',
                        Finding::SEVERITY_BREAKING,
                        'NUL byte in $locales array passed to setlocale() throws ValueError',
                        'In PHP 8.6, setlocale() throws a ValueError when a locale name contains NUL bytes.',
                        'Remove NUL bytes from all locale names passed to setlocale().',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                    break;
                }
            }
        }

        for ($i = 2; $i < count($args); $i++) {
            if ($args[$i]->value instanceof String_ && str_contains($args[$i]->value->value, "\0")) {
                $this->addFinding(
                    $node->getStartLine(),
                    'standard.nul_byte_value_error',
                    'Standard',
                    Finding::SEVERITY_BREAKING,
                    'NUL byte in argument to setlocale() throws ValueError',
                    'In PHP 8.6, setlocale() throws a ValueError when a locale name contains NUL bytes.',
                    'Remove NUL bytes from all locale names passed to setlocale().',
                    RuleRegistry::URL_INCOMPATIBLE
                );
                break;
            }
        }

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
     * Checks GMP <<, >>, and ** operators for lossy float or negative integer right operands.
     *
     * @param Expr $left Left operand expression.
     * @param Expr $right Right operand expression.
     * @param string $operator Operator symbol for reporting.
     * @param int $line Source line number.
     * @return void
     */
    private function checkGmpOperator(Expr $left, Expr $right, string $operator, int $line): void
    {
        if ($this->inferExprType($left) !== 'gmp') {
            return;
        }

        $floatVal = $this->extractFloatLiteral($right);
        if ($floatVal !== null && $this->isLossyFloatToInt($floatVal)) {
            $this->addFinding(
                $line,
                'gmp.operator_lossy_float',
                'GMP',
                Finding::SEVERITY_DEPRECATED,
                'Lossy float right operand for GMP "' . $operator . '" operator is deprecated',
                'In PHP 8.6, using a float right operand that loses precision when converted to int with GMP "' . $operator . '" emits a deprecation notice.',
                'Convert the right operand explicitly to an int (e.g. (int) or round()/floor()) before applying "' . $operator . '".',
                RuleRegistry::URL_DEPRECATED
            );
            return;
        }

        $intVal = $this->extractIntLiteral($right);
        if ($intVal !== null && $intVal < 0) {
            $this->addFinding(
                $line,
                'gmp.unsigned_long_out_of_range',
                'GMP',
                Finding::SEVERITY_BREAKING,
                'Negative right operand for GMP "' . $operator . '" operator throws ValueError',
                'In PHP 8.6, GMP shift and exponentiation operators throw a ValueError when the right operand (' . $intVal . ') is outside the unsigned long range.',
                'Ensure the right operand for GMP "' . $operator . '" is a non-negative integer within unsigned long range.',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }
    }

    /**
     * Checks GMP functions requiring an unsigned long argument for negative integer literals.
     *
     * @param FuncCall $node Function call node.
     * @param string $funcLower Lowercase function name.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkGmpUnsignedLongFuncCall(FuncCall $node, string $funcLower, array $args): void
    {
        $argSpec = [
            'gmp_fact' => [0, 'num'],
            'gmp_pow' => [1, 'exponent'],
            'gmp_binomial' => [1, 'k'],
            'gmp_root' => [1, 'nth'],
            'gmp_rootrem' => [1, 'nth'],
        ];
        [$argIdx, $argName] = $argSpec[$funcLower];
        $targetArg = $this->getArg($args, $argIdx, $argName);
        if ($targetArg === null) {
            return;
        }

        $intVal = $this->extractIntLiteral($targetArg->value);
        if ($intVal !== null && $intVal < 0) {
            $this->addFinding(
                $node->getStartLine(),
                'gmp.unsigned_long_out_of_range',
                'GMP',
                Finding::SEVERITY_BREAKING,
                'Negative $' . $argName . ' passed to ' . $funcLower . '() throws ValueError',
                'In PHP 8.6, ' . $funcLower . '() throws a ValueError when $' . $argName . ' (' . $intVal . ') does not fit into an unsigned long.',
                'Pass a non-negative integer within the unsigned long range.',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }
    }

    /**
     * Checks Phar::mungServer() for invalid string entries outside the 4 allowed server variables.
     *
     * @param int $line Source line number.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkPharMungServer(int $line, array $args): void
    {
        $varsArg = $this->getArg($args, 0, 'variables');
        if ($varsArg === null || !$varsArg->value instanceof Array_) {
            return;
        }

        $allowed = ['REQUEST_URI', 'PHP_SELF', 'SCRIPT_NAME', 'SCRIPT_FILENAME'];
        foreach ($varsArg->value->items as $item) {
            if ($item instanceof ArrayItem && $item->value instanceof String_) {
                if (!in_array($item->value->value, $allowed, true)) {
                    $this->addFinding(
                        $line,
                        'phar.mungserver_invalid_entry',
                        'Phar',
                        Finding::SEVERITY_BREAKING,
                        'Invalid entry "' . $item->value->value . '" passed to Phar::mungServer()',
                        'In PHP 8.6, Phar::mungServer() throws an exception when $variables contains any string other than REQUEST_URI, PHP_SELF, SCRIPT_NAME, or SCRIPT_FILENAME.',
                        'Remove "' . $item->value->value . '" and pass only allowed server variable names.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                    return;
                }
            }
        }
    }

    /**
     * Checks UConverter::transcode() for from_subst / to_subst option values longer than 127 bytes.
     *
     * @param int $line Source line number.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkUConverterTranscode(int $line, array $args): void
    {
        $optionsArg = $this->getArg($args, 3, 'options');
        if ($optionsArg === null || !$optionsArg->value instanceof Array_) {
            return;
        }

        foreach ($optionsArg->value->items as $item) {
            if (
                $item instanceof ArrayItem
                && $item->key instanceof String_
                && ($item->key->value === 'from_subst' || $item->key->value === 'to_subst')
                && $item->value instanceof String_
                && strlen($item->value->value) > 127
            ) {
                $this->addFinding(
                    $line,
                    'intl.uconverter_subst_too_long',
                    'Intl',
                    Finding::SEVERITY_BREAKING,
                    'UConverter::transcode() "' . $item->key->value . '" option exceeds 127 bytes',
                    'In PHP 8.6, UConverter::transcode() rejects "' . $item->key->value . '" values longer than 127 bytes instead of silently truncating them.',
                    'Shorten the "' . $item->key->value . '" substitution string to 127 bytes or fewer.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
                return;
            }
        }
    }

    /**
     * Checks ZipArchive::addGlob() and ZipArchive::addPattern() $options array literal types.
     *
     * @param MethodCall $node Method call node.
     * @param string $methodName Method name for reporting.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkZipAddOptions(MethodCall $node, string $methodName, array $args): void
    {
        $optionsArg = $this->getArg($args, 2, 'options');
        if ($optionsArg === null || !$optionsArg->value instanceof Array_) {
            return;
        }

        foreach ($optionsArg->value->items as $item) {
            if (!$item instanceof ArrayItem || !$item->key instanceof String_) {
                continue;
            }
            $key = $item->key->value;
            $val = $item->value;

            if ($key === 'remove_all_path') {
                if (
                    $val instanceof String_
                    || $val instanceof Int_
                    || $val instanceof Float_
                    || $val instanceof Array_
                    || $this->isNullLiteral($val)
                    || $this->isKnownObjectExpr($val)
                ) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'zip.addglob_pattern_invalid_option',
                        'Zip',
                        Finding::SEVERITY_BREAKING,
                        'Non-bool value for "remove_all_path" in ZipArchive::' . $methodName . '()',
                        'In PHP 8.6, ZipArchive::' . $methodName . '() raises a TypeError when the "remove_all_path" option is not of type bool.',
                        'Pass true or false for the "remove_all_path" option.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            } elseif (in_array($key, ['comp_method', 'comp_flags', 'enc_method'], true)) {
                if (
                    $this->isNonNumericStringLiteral($val)
                    || $val instanceof Float_
                    || $val instanceof Array_
                    || $this->isBoolLiteral($val, true)
                    || $this->isBoolLiteral($val, false)
                    || $this->isNullLiteral($val)
                    || $this->isKnownObjectExpr($val)
                ) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'zip.addglob_pattern_invalid_option',
                        'Zip',
                        Finding::SEVERITY_BREAKING,
                        'Non-int value for "' . $key . '" in ZipArchive::' . $methodName . '()',
                        'In PHP 8.6, ZipArchive::' . $methodName . '() raises a TypeError when the "' . $key . '" option is not of type int.',
                        'Pass an integer value for the "' . $key . '" option.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        }
    }

    /**
     * Checks socket_set_option() / socket_setopt() with SO_ATTACH_REUSEPORT_CBPF.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkSocketSetOptionCall(FuncCall $node, array $args): void
    {
        $optionArg = $this->getArg($args, 2, 'option');
        if ($optionArg === null || !$optionArg->value instanceof ConstFetch) {
            return;
        }

        $optConst = ltrim($this->resolveNameString($optionArg->value->name), '\\');
        if ($optConst !== 'SO_ATTACH_REUSEPORT_CBPF') {
            return;
        }

        $levelArg = $this->getArg($args, 1, 'level');
        if ($levelArg !== null) {
            $lvl = $levelArg->value;
            $invalidLevel = false;
            if ($lvl instanceof ConstFetch) {
                $lvlConst = ltrim($this->resolveNameString($lvl->name), '\\');
                if ($lvlConst !== 'SOL_SOCKET') {
                    $invalidLevel = true;
                }
            } elseif (
                $lvl instanceof String_
                || $lvl instanceof Float_
                || $lvl instanceof Array_
                || $this->isKnownObjectExpr($lvl)
            ) {
                $invalidLevel = true;
            }
            if ($invalidLevel) {
                $this->addFinding(
                    $node->getStartLine(),
                    'sockets.so_attach_reuseport_cbpf',
                    'Sockets',
                    Finding::SEVERITY_BREAKING,
                    'socket_set_option() with SO_ATTACH_REUSEPORT_CBPF requires SOL_SOCKET level',
                    'In PHP 8.6, socket_set_option() with SO_ATTACH_REUSEPORT_CBPF requires $level to be SOL_SOCKET; any other level emits a warning and returns false.',
                    'Pass SOL_SOCKET as the $level argument.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }

        $valueArg = $this->getArg($args, 3, 'value');
        if ($valueArg !== null) {
            $val = $valueArg->value;
            if (
                $val instanceof String_
                || $val instanceof Float_
                || $val instanceof Array_
                || $this->isBoolLiteral($val, true)
                || $this->isBoolLiteral($val, false)
                || $this->isNullLiteral($val)
                || $this->isKnownObjectExpr($val)
            ) {
                $this->addFinding(
                    $node->getStartLine(),
                    'sockets.so_attach_reuseport_cbpf',
                    'Sockets',
                    Finding::SEVERITY_BREAKING,
                    'socket_set_option() with SO_ATTACH_REUSEPORT_CBPF requires an int $value',
                    'In PHP 8.6, socket_set_option() with SO_ATTACH_REUSEPORT_CBPF throws a TypeError if $value is not of type int.',
                    'Pass an integer $value (e.g. 0 to detach or a valid integer option value).',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Checks GD functions that tightened argument type/value validation in PHP 8.6.
     *
     * @param FuncCall $node Function call node.
     * @param string $funcLower Lowercase function name.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkGdCall(FuncCall $node, string $funcLower, array $args): void
    {
        if ($funcLower === 'imagesetstyle') {
            $styleArg = $this->getArg($args, 1, 'style');
            if ($styleArg !== null && $styleArg->value instanceof Array_) {
                foreach ($styleArg->value->items as $item) {
                    if (!$item instanceof ArrayItem) {
                        continue;
                    }
                    $val = $item->value;
                    if (
                        $this->isNonNumericStringLiteral($val)
                        || $val instanceof Array_
                        || $this->isBoolLiteral($val, true)
                        || $this->isBoolLiteral($val, false)
                        || $this->isNullLiteral($val)
                        || $this->isKnownObjectExpr($val)
                    ) {
                        $this->addFinding(
                            $node->getStartLine(),
                            'gd.invalid_argument_type',
                            'GD',
                            Finding::SEVERITY_BREAKING,
                            'Invalid element type in imagesetstyle() $style array',
                            'In PHP 8.6, imagesetstyle() validates the types of elements in $style and raises a TypeError / ValueError for invalid values.',
                            'Ensure every element in the $style array is an integer color identifier.',
                            RuleRegistry::URL_INCOMPATIBLE
                        );
                        return;
                    }
                }
            }
            return;
        }

        if ($funcLower === 'imagecrop') {
            $rectArg = $this->getArg($args, 1, 'rectangle');
            if ($rectArg !== null && $rectArg->value instanceof Array_) {
                foreach ($rectArg->value->items as $item) {
                    if (!$item instanceof ArrayItem || !$item->key instanceof String_) {
                        continue;
                    }
                    $key = $item->key->value;
                    if (!in_array($key, ['x', 'y', 'width', 'height'], true)) {
                        continue;
                    }
                    $val = $item->value;
                    $intVal = $this->extractIntLiteral($val);
                    if (
                        $this->isNonNumericStringLiteral($val)
                        || $val instanceof Array_
                        || $this->isBoolLiteral($val, true)
                        || $this->isBoolLiteral($val, false)
                        || $this->isNullLiteral($val)
                        || $this->isKnownObjectExpr($val)
                        || (($key === 'width' || $key === 'height') && $intVal !== null && $intVal <= 0)
                    ) {
                        $this->addFinding(
                            $node->getStartLine(),
                            'gd.invalid_argument_type',
                            'GD',
                            Finding::SEVERITY_BREAKING,
                            'Invalid "' . $key . '" value in imagecrop() $rectangle array',
                            'In PHP 8.6, imagecrop() validates the types and values of $rectangle entries and raises a TypeError / ValueError for invalid values.',
                            'Pass valid integers for x, y, width (> 0), and height (> 0) in $rectangle.',
                            RuleRegistry::URL_INCOMPATIBLE
                        );
                        return;
                    }
                }
            }
            return;
        }

        if ($funcLower === 'imagefilter') {
            $filterArg = $this->getArg($args, 1, 'filter');
            if ($filterArg === null || !$filterArg->value instanceof ConstFetch) {
                return;
            }
            if (ltrim($this->resolveNameString($filterArg->value->name), '\\') !== 'IMG_FILTER_CONVOLUTION') {
                return;
            }
            if (isset($args[2]) && $args[2]->value instanceof Array_) {
                foreach ($args[2]->value->items as $rowItem) {
                    if (!$rowItem instanceof ArrayItem) {
                        continue;
                    }
                    if (!$rowItem->value instanceof Array_) {
                        if (
                            $rowItem->value instanceof String_
                            || $rowItem->value instanceof Int_
                            || $rowItem->value instanceof Float_
                            || $this->isBoolLiteral($rowItem->value, true)
                            || $this->isBoolLiteral($rowItem->value, false)
                            || $this->isNullLiteral($rowItem->value)
                        ) {
                            $this->addFinding(
                                $node->getStartLine(),
                                'gd.invalid_argument_type',
                                'GD',
                                Finding::SEVERITY_BREAKING,
                                'Invalid convolution matrix passed to imagefilter()',
                                'In PHP 8.6, imagefilter() validates array argument types and values and raises a TypeError / ValueError for invalid entries.',
                                'Pass a 3x3 array of numeric float/int values for IMG_FILTER_CONVOLUTION.',
                                RuleRegistry::URL_INCOMPATIBLE
                            );
                            return;
                        }
                        continue;
                    }
                    foreach ($rowItem->value->items as $cell) {
                        if (!$cell instanceof ArrayItem) {
                            continue;
                        }
                        $val = $cell->value;
                        if (
                            $this->isNonNumericStringLiteral($val)
                            || $val instanceof Array_
                            || $this->isBoolLiteral($val, true)
                            || $this->isBoolLiteral($val, false)
                            || $this->isNullLiteral($val)
                            || $this->isKnownObjectExpr($val)
                        ) {
                            $this->addFinding(
                                $node->getStartLine(),
                                'gd.invalid_argument_type',
                                'GD',
                                Finding::SEVERITY_BREAKING,
                                'Invalid element in imagefilter() convolution matrix',
                                'In PHP 8.6, imagefilter() validates array argument types and values and raises a TypeError / ValueError for invalid entries.',
                                'Ensure all convolution matrix entries are numeric values.',
                                RuleRegistry::URL_INCOMPATIBLE
                            );
                            return;
                        }
                    }
                }
            }
            return;
        }

        if ($funcLower === 'imageaffinematrixget') {
            $optionsArg = $this->getArg($args, 1, 'options');
            if ($optionsArg !== null) {
                $val = $optionsArg->value;
                if (
                    $this->isNonNumericStringLiteral($val)
                    || $this->isBoolLiteral($val, true)
                    || $this->isBoolLiteral($val, false)
                    || $this->isNullLiteral($val)
                    || $this->isKnownObjectExpr($val)
                ) {
                    $this->addFinding(
                        $node->getStartLine(),
                        'gd.invalid_argument_type',
                        'GD',
                        Finding::SEVERITY_BREAKING,
                        'Invalid $options type passed to imageaffinematrixget()',
                        'In PHP 8.6, imageaffinematrixget() enforces the documented array|float type for $options and raises a TypeError for invalid types.',
                        'Pass an array or float value for $options.',
                        RuleRegistry::URL_INCOMPATIBLE
                    );
                }
            }
        }
    }

    /**
     * Checks curl_setopt() and curl_setopt_array() for CURLOPT_READFUNCTION closures returning invalid int literals.
     *
     * @param FuncCall $node Function call node.
     * @param string $funcLower Lowercase function name.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkCurlSetoptCall(FuncCall $node, string $funcLower, array $args): void
    {
        if ($funcLower === 'curl_setopt') {
            $optArg = $this->getArg($args, 1, 'option');
            $valArg = $this->getArg($args, 2, 'value');
            if (
                $optArg !== null
                && $optArg->value instanceof ConstFetch
                && ltrim($this->resolveNameString($optArg->value->name), '\\') === 'CURLOPT_READFUNCTION'
                && $valArg !== null
            ) {
                $this->checkCurlReadfunctionCallback($valArg->value);
            }
            return;
        }

        if ($funcLower === 'curl_setopt_array') {
            $optsArg = $this->getArg($args, 1, 'options');
            if ($optsArg === null || !$optsArg->value instanceof Array_) {
                return;
            }
            foreach ($optsArg->value->items as $item) {
                if (
                    $item instanceof ArrayItem
                    && $item->key instanceof ConstFetch
                    && ltrim($this->resolveNameString($item->key->name), '\\') === 'CURLOPT_READFUNCTION'
                ) {
                    $this->checkCurlReadfunctionCallback($item->value);
                }
            }
        }
    }

    /**
     * Inspects an inline closure or arrow function registered as CURLOPT_READFUNCTION for invalid int return literals.
     *
     * @param Expr $callback Callback expression.
     * @return void
     */
    private function checkCurlReadfunctionCallback(Expr $callback): void
    {
        $returnExprs = [];
        if ($callback instanceof ArrowFunction) {
            $returnExprs[] = [$callback->expr, $callback->getStartLine()];
        } elseif ($callback instanceof Closure) {
            $this->collectDirectReturnExprs($callback->stmts, $returnExprs);
        } else {
            return;
        }

        foreach ($returnExprs as [$expr, $line]) {
            $intVal = $this->extractIntLiteral($expr);
            if ($intVal !== null && $intVal !== 0 && $intVal !== 0x10000000 && $intVal !== 0x10000001) {
                $this->addFinding(
                    $line,
                    'curl.readfunction_invalid_return',
                    'Curl',
                    Finding::SEVERITY_BREAKING,
                    'CURLOPT_READFUNCTION callback returns invalid integer (' . $intVal . ')',
                    'In PHP 8.6, a CURLOPT_READFUNCTION callback throws a ValueError when returning an integer other than 0, CURL_READFUNC_ABORT, or CURL_READFUNC_PAUSE.',
                    'Return a string chunk, 0 (or ""), CURL_READFUNC_ABORT, or CURL_READFUNC_PAUSE.',
                    RuleRegistry::URL_INCOMPATIBLE
                );
            }
        }
    }

    /**
     * Collects direct Return_ expressions within statements without descending into nested functions/closures/classes.
     *
     * @param array<int, Node> $nodes AST nodes.
     * @param array<int, array{0: Expr, 1: int}> $out Collected [expr, line] pairs.
     * @return void
     */
    private function collectDirectReturnExprs(array $nodes, array &$out): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Return_) {
                if ($node->expr !== null) {
                    $out[] = [$node->expr, $node->getStartLine()];
                }
                continue;
            }
            if (
                $node instanceof Closure
                || $node instanceof ArrowFunction
                || $node instanceof Function_
                || $node instanceof ClassLike
            ) {
                continue;
            }
            foreach ($node->getSubNodeNames() as $subName) {
                $sub = $node->$subName;
                if ($sub instanceof Node) {
                    $this->collectDirectReturnExprs([$sub], $out);
                } elseif (is_array($sub)) {
                    $childNodes = [];
                    foreach ($sub as $item) {
                        if ($item instanceof Node) {
                            $childNodes[] = $item;
                        }
                    }
                    if ($childNodes !== []) {
                        $this->collectDirectReturnExprs($childNodes, $out);
                    }
                }
            }
        }
    }

    /**
     * Checks array access on Dom\DtdNamedNodeMap for negative or > INT_MAX integer literal indexes.
     *
     * @param ArrayDimFetch $node Array dim fetch node.
     * @return void
     */
    private function checkArrayDimFetch(ArrayDimFetch $node): void
    {
        if ($node->dim === null) {
            return;
        }

        if ($this->inferExprType($node->var) !== 'dom\\dtdnamednodemap') {
            return;
        }

        $intVal = $this->extractIntLiteral($node->dim);
        if ($intVal === null) {
            return;
        }

        if ($intVal < 0) {
            $this->addFinding(
                $node->getStartLine(),
                'dom.dtdnamednodemap_invalid_index',
                'DOM',
                Finding::SEVERITY_REVIEW,
                'Negative index (' . $intVal . ') on Dom\DtdNamedNodeMap now returns null',
                'In PHP 8.6, negative integer array access on Dom\DtdNamedNodeMap returns null instead of the first node.',
                'Use a non-negative index (e.g. 0) when accessing Dom\DtdNamedNodeMap entries.',
                RuleRegistry::URL_INCOMPATIBLE
            );
        } elseif ($intVal > 2147483647) {
            $this->addFinding(
                $node->getStartLine(),
                'dom.dtdnamednodemap_invalid_index',
                'DOM',
                Finding::SEVERITY_BREAKING,
                'Out-of-range index (' . $intVal . ') on Dom\DtdNamedNodeMap throws ValueError',
                'In PHP 8.6, array access on Dom\DtdNamedNodeMap with an integer index greater than INT_MAX raises a ValueError instead of overflowing.',
                'Ensure the index passed to Dom\DtdNamedNodeMap is between 0 and INT_MAX.',
                RuleRegistry::URL_INCOMPATIBLE
            );
        }
    }

    /**
     * Checks whether a statement list contains a call to parent::<method>() without entering nested classes.
     *
     * @param array<int, Node> $nodes AST nodes.
     * @param string $methodLower Lowercase method name.
     * @return bool
     */
    private function stmtsContainParentMethodCall(array $nodes, string $methodLower): bool
    {
        foreach ($nodes as $node) {
            if ($node instanceof ClassLike) {
                continue;
            }
            if (
                $node instanceof StaticCall
                && $node->class instanceof Name
                && strtolower($node->class->toString()) === 'parent'
                && $node->name instanceof Identifier
                && strtolower($node->name->toString()) === $methodLower
            ) {
                return true;
            }
            foreach ($node->getSubNodeNames() as $subName) {
                $sub = $node->$subName;
                if ($sub instanceof Node) {
                    if ($this->stmtsContainParentMethodCall([$sub], $methodLower)) {
                        return true;
                    }
                } elseif (is_array($sub)) {
                    $childNodes = [];
                    foreach ($sub as $item) {
                        if ($item instanceof Node) {
                            $childNodes[] = $item;
                        }
                    }
                    if ($childNodes !== [] && $this->stmtsContainParentMethodCall($childNodes, $methodLower)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Checks session_set_save_handler() object calls for missing create_sid() or validateId() methods.
     *
     * @param FuncCall $node Function call node.
     * @param array<int, Arg> $args Arguments.
     * @return void
     */
    private function checkSessionSetSaveHandlerCall(FuncCall $node, array $args): void
    {
        if (count($args) > 2) {
            return;
        }

        $handlerArg = $this->getArg($args, 0, 'session_handler');
        if ($handlerArg === null) {
            return;
        }

        $expr = $handlerArg->value;
        $classLabel = '';
        $definedMethods = [];

        if ($expr instanceof New_ && $expr->class instanceof Class_) {
            $anon = $expr->class;
            if ($anon->getTraitUses() !== []) {
                return;
            }
            $anonImplements = [];
            foreach ($anon->implements as $iface) {
                $anonImplements[] = ltrim(strtolower($this->resolveNameString($iface)), '\\');
            }
            $anonExtends = $anon->extends !== null
                ? ltrim(strtolower($this->resolveNameString($anon->extends)), '\\')
                : '';

            // Avoid duplicate finding when enterClassLike() already reports SessionHandlerInterface on this anonymous class.
            if (in_array('sessionhandlerinterface', $anonImplements, true) && $anonExtends !== 'sessionhandler') {
                return;
            }

            foreach ($anon->getMethods() as $method) {
                $definedMethods[strtolower($method->name->toString())] = true;
            }
            if ($anonExtends !== '') {
                $inherited = $this->collectSameFileClassMethods($anonExtends);
                if ($inherited === null) {
                    return;
                }
                $definedMethods = array_merge($inherited, $definedMethods);
            }
            $classLabel = '(anonymous class)';
        } else {
            $type = $this->inferExprType($expr);
            if ($type === null) {
                return;
            }
            if ($type === 'stdclass') {
                $classLabel = 'stdClass';
            } elseif (isset($this->fileClassDefs[$type])) {
                $collected = $this->collectSameFileClassMethods($type);
                if ($collected === null) {
                    return;
                }
                $definedMethods = $collected;
                $classLabel = $this->fileClassDefs[$type]['name'];
            } else {
                return;
            }
        }

        $missing = [];
        if (!isset($definedMethods['create_sid'])) {
            $missing[] = 'create_sid()';
        }
        if (!isset($definedMethods['validateid'])) {
            $missing[] = 'validateId()';
        }

        if ($missing !== []) {
            $this->addFinding(
                $node->getStartLine(),
                'session.set_save_handler_missing_methods',
                'Session',
                Finding::SEVERITY_DEPRECATED,
                'Object passed to session_set_save_handler() is missing required methods',
                'Passing an instance of "' . $classLabel . '" without ' . implode(' and ', $missing) . ' to session_set_save_handler() is deprecated in PHP 8.6.',
                'Implement both create_sid(): string and validateId(string $id): bool on the session handler class.',
                RuleRegistry::URL_RFC_DEPRECATIONS . '#deprecate_passing_a_sessionhandler_object_to_session_set_save_handler_which_does_not_contain_the_create_sid_and_validateid'
            );
        }
    }

    /**
     * Collects lowercase method names for a same-file class and its same-file parent chain.
     * Returns null when a parent is SessionHandler, external/unknown, or any class uses traits.
     *
     * @param string $fqcnLower Lowercase FQCN.
     * @return array<string, bool>|null
     */
    private function collectSameFileClassMethods(string $fqcnLower): ?array
    {
        $methods = [];
        $visited = [];
        $current = $fqcnLower;

        while ($current !== '') {
            if ($current === 'sessionhandler') {
                return null;
            }
            if (isset($visited[$current]) || !isset($this->fileClassDefs[$current])) {
                return null;
            }
            $visited[$current] = true;
            $def = $this->fileClassDefs[$current];
            if ($def['hasTraits']) {
                return null;
            }
            $methods = array_merge($def['methods'], $methods);
            $current = $def['extends'];
        }

        return $methods;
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
            $gmpFactoryFunctions = [
                'gmp_abs',
                'gmp_add',
                'gmp_and',
                'gmp_binomial',
                'gmp_com',
                'gmp_div',
                'gmp_div_q',
                'gmp_div_r',
                'gmp_fact',
                'gmp_gcd',
                'gmp_import',
                'gmp_init',
                'gmp_invert',
                'gmp_lcm',
                'gmp_mod',
                'gmp_mul',
                'gmp_neg',
                'gmp_nextprime',
                'gmp_or',
                'gmp_pow',
                'gmp_powm',
                'gmp_prevprime',
                'gmp_random_bits',
                'gmp_random_range',
                'gmp_root',
                'gmp_sqrt',
                'gmp_sub',
                'gmp_xor',
            ];
            if (in_array($fn, $gmpFactoryFunctions, true)) {
                return 'gmp';
            }
        }

        if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
            $cls = ltrim(strtolower($this->resolveNameString($expr->class)), '\\');
            $m = strtolower($expr->name->toString());
            if (
                $cls === 'intlbreakiterator'
                && in_array(
                    $m,
                    [
                        'createwordinstance',
                        'createcharacterinstance',
                        'createlineinstance',
                        'createsentenceinstance',
                        'createtitleinstance',
                        'createcodepointinstance',
                    ],
                    true
                )
            ) {
                return 'intlbreakiterator';
            }
        }

        if ($expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
            $ownerType = $this->inferExprType($expr->var);
            if (
                $ownerType === 'dom\\documenttype'
                && in_array($expr->name->toString(), ['entities', 'notations'], true)
            ) {
                return 'dom\\dtdnamednodemap';
            }
        }

        if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            $receiverType = $this->inferExprType($expr->var);
            if ($receiverType !== null) {
                $methodLower = strtolower($expr->name->toString());
                if (in_array($receiverType, ['reflectionclass', 'reflectionobject', 'reflectionenum'], true)) {
                    $factoryMap = [
                        'getproperty' => 'reflectionproperty',
                        'getmethod' => 'reflectionmethod',
                        'getconstructor' => 'reflectionmethod',
                        'getreflectionconstant' => 'reflectionclassconstant',
                        'getparentclass' => 'reflectionclass',
                        'getextension' => 'reflectionextension',
                    ];
                    if (isset($factoryMap[$methodLower])) {
                        return $factoryMap[$methodLower];
                    }
                } elseif (
                    in_array(
                        $receiverType,
                        [
                            'reflectionproperty',
                            'reflectionmethod',
                            'reflectionclassconstant',
                            'reflectionenumunitcase',
                            'reflectionenumbackedcase',
                            'reflectionparameter',
                        ],
                        true
                    )
                    && $methodLower === 'getdeclaringclass'
                ) {
                    return 'reflectionclass';
                } elseif (
                    in_array($receiverType, ['reflectionfunction', 'reflectionfunctionabstract', 'reflectionmethod'], true)
                    && $methodLower === 'getextension'
                ) {
                    return 'reflectionextension';
                }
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
     * Checks whether an expression is the null literal.
     *
     * @param Expr $expr Expression node.
     * @return bool
     */
    private function isNullLiteral(Expr $expr): bool
    {
        return $expr instanceof ConstFetch && strtolower($expr->name->toString()) === 'null';
    }

    /**
     * Checks whether an expression is a non-numeric string literal.
     *
     * @param Expr $expr Expression node.
     * @return bool
     */
    private function isNonNumericStringLiteral(Expr $expr): bool
    {
        return $expr instanceof String_ && !is_numeric(trim($expr->value));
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
     * Recursively checks whether an array literal contains any statically known object value.
     *
     * @param Array_ $array Array literal node.
     * @return bool
     */
    private function arrayContainsKnownObject(Array_ $array): bool
    {
        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem) {
                continue;
            }
            if ($item->value instanceof Array_) {
                if ($this->arrayContainsKnownObject($item->value)) {
                    return true;
                }
            } elseif ($this->isKnownObjectExpr($item->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extracts a float literal (including negative literals like -1.5).
     *
     * @param Expr $expr Expression node.
     * @return float|null
     */
    private function extractFloatLiteral(Expr $expr): ?float
    {
        if ($expr instanceof Float_) {
            return $expr->value;
        }
        if ($expr instanceof UnaryMinus && $expr->expr instanceof Float_) {
            return -$expr->expr->value;
        }

        return null;
    }

    /**
     * Checks whether converting a float value to int loses precision.
     *
     * @param float $value Float value.
     * @return bool
     */
    private function isLossyFloatToInt(float $value): bool
    {
        if (!is_finite($value)) {
            return true;
        }
        if ($value < (float) PHP_INT_MIN || $value >= 9223372036854775808.0) {
            return true;
        }

        return fmod($value, 1.0) !== 0.0;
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
