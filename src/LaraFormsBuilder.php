<?php

namespace WisamAlhennawi\LaraFormsBuilder;

use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

trait LaraFormsBuilder
{
    public $model;

    public $mode;

    public $confirmBeforeSubmit = false;

    public $submitButtonLabel;

    public $cancelButtonLabel;

    public $headView;

    #[Locked]
    public $customButtonView;

    public $fields;

    public bool $hasSession = true;

    public bool $disableSaveButton = false;

    public array $rules;

    public array $validationAttributes;

    public string $customSuccessMessage = '';

    public array $formProperties = [];

    public $scrollToFirstError = false;

    public string $groupRepeaterPrefix = 'group_repeater_';

    /**
     * get field keys from fields array
     */
    public function getFieldKeys(bool $withRepeatedFields = false): array
    {
        // get all keys from fields array
        return array_map(function ($field) {
            return $field['key'];
        }, $this->getFieldsFlat($withRepeatedFields));
    }

    /**
     * get all fields from fields array as flat array
     */
    public function getFieldsFlat(bool $withRepeatedFields = false): array
    {
        $fieldsToFlat = $this->fields();

        if ($withRepeatedFields === true) {
            $fieldsToFlat = $this->fields;
        }

        $fields = [];
        foreach ($fieldsToFlat as $key => $field) {
            if (! isset($this->hasTabs) || ! $this->hasTabs) {
                if (is_numeric($key) && isset($field['fields'])) {
                    foreach ($field['fields'] as $k => $f) {
                        $fields[] = [
                            'key' => $k,
                            'field' => $f,
                        ];
                    }
                } else {
                    $fields[] = [
                        'key' => $key,
                        'field' => $field,
                    ];
                }
            } else {
                // tabs
                $tabFields = $field['content'] ?? [];
                foreach ($tabFields as $tabFieldKey => $tabFieldValue) {
                    // check if the field is tab
                    if ($tabFieldKey == 'fields' && is_array($tabFieldValue)) {
                        foreach ($tabFieldValue as $k => $f) {
                            $fields[] = [
                                'key' => $k,
                                'field' => $f,
                            ];
                        }
                    } elseif (is_numeric($tabFieldKey)) {
                        if (isset($tabFieldValue['fields'])) {
                            foreach ($tabFieldValue['fields'] as $k => $f) {
                                $fields[] = [
                                    'key' => $k,
                                    'field' => $f,
                                ];
                            }
                        } else {
                            // TODO: Check when this condition is accomplished
                            $fields[] = [
                                'key' => $tabFieldKey,
                                'field' => $tabFieldValue,
                            ];
                        }
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * @param  $field  array
     * @param  $key  string
     * @param  $modelRules  array
     */
    private function getFieldRules(array $field, string $key, array $modelRules): string
    {
        $fieldRules = '';

        // check if the field has rules or the model has rules for this field
        if (isset($field['rules'])) {
            $fieldRules = $field['rules'];
        } elseif (isset($modelRules[$key])) {
            $fieldRules = $modelRules[$key];
        }

        return $fieldRules;
    }

    private function getFieldRulesAndValidationAttributes(): array
    {
        // @phpstan-ignore-next-line
        $modelRules = get_class($this->model)::$rules ?? [];
        $fieldRules = [];
        $fieldValidationAttributes = [];
        foreach ($this->fields() as $key => $field) {
            if (! isset($this->hasTabs) || ! $this->hasTabs) {
                if (is_numeric($key) && isset($field['fields'])) {
                    foreach ($field['fields'] as $key => $field) {
                        $fieldRules['formProperties.'.$key] = $this->getFieldRules($field, $key, $modelRules);
                        $fieldValidationAttributes['formProperties.'.$key] = $this->getFieldValidationAttribute($field, $key);
                    }
                } else {
                    $fieldRules['formProperties.'.$key] = $this->getFieldRules($field, $key, $modelRules);
                    $fieldValidationAttributes['formProperties.'.$key] = $this->getFieldValidationAttribute($field, $key);
                }
            } else {
                // tabs
                $tabContents = $field['content'] ?? [];
                foreach ($tabContents as $tabKey => $tabContent) {
                    // check if the field is tab
                    if ($tabKey == 'fields' && is_array($tabContent)) {
                        foreach ($tabContent as $key => $field) {
                            $fieldRules['formProperties.'.$key] = $this->getFieldRules($field, $key, $modelRules);
                            $fieldValidationAttributes['formProperties.'.$key] = $this->getFieldValidationAttribute($field, $key);
                        }
                    } elseif (is_numeric($tabKey)) {
                        if (isset($tabContent['fields'])) {
                            foreach ($tabContent['fields'] as $k => $f) {
                                $fieldRules['formProperties.'.$k] = $this->getFieldRules($f, $k, $modelRules);
                                $fieldValidationAttributes['formProperties.'.$k] = $this->getFieldValidationAttribute($f, $k);
                            }
                        } else {
                            $fieldRules['formProperties.'.$key] = $this->getFieldRules($tabContent, $tabKey, $modelRules);
                            $fieldValidationAttributes['formProperties.'.$key] = $this->getFieldValidationAttribute($field, $key);
                        }
                    }
                }
            }
        }

        return [$fieldRules, $fieldValidationAttributes];
    }

    private function getFieldValidationAttribute($field, $key)
    {
        if (isset($field['validationAttribute'])) {
            return $field['validationAttribute'];
        }

        return $field['label'] ?? $key;
    }

    /**
     * Check if the form is a multi step form
     */
    public function isMultiStepForm(): bool
    {
        return isset($this->isMultiStep) && $this->isMultiStep;
    }

    /**
     * It should be called in mount method which runs once, immediately after the component is instantiated, but before render() is called. This is only called once on initial page load and never called again, even on component refreshes
     * It will set the model, mode, submitButtonLabel, cancelButtonLabel, form properties
     */
    protected function mountForm($model, $configurations = []): void
    {
        $this->model = $model;
        [$this->rules, $this->validationAttributes] = $this->getFieldRulesAndValidationAttributes();

        if (str_ends_with(Route::currentRouteName(), '.show') && ! $this->mode) {
            $this->mode = 'view';
        }
        // TODO : add configuration for submit and cancel button labels
        $this->cancelButtonLabel = $this->mode == 'view' ? __('Back') : __('Cancel');
        $this->submitButtonLabel = __('Save');

        ($this->mode == 'view') ? '' : ((filled($this->model) && $this->model->exists) ? $this->mode = 'update' : $this->mode = 'create');

        // loop through configurations and set them
        foreach ($configurations as $key => $value) {
            $this->{$key} = $value;
        }

        $this->beforeFormProperties();
        $this->setFormProperties();
        $this->afterFormProperties();

        $this->fields = $this->fields();

        $this->setRepeatedFields();

        if ($this->isMultiStepForm()) {
            // @phpstan-ignore-next-line
            $this->initSteps();
        }
    }

    /**
     * It can be used to set options, values, etc. before setting the form properties
     */
    protected function beforeFormProperties(): void {}

    protected function setRepeatedFields(): void {}

    /**
     * Set form properties
     */
    protected function setFormProperties(): void
    {
        // get all fields
        $fields = $this->getFieldsFlat();
        // set field values
        foreach ($fields as $field) {
            if (filled($this->model) && $this->model->exists) {
                $this->formProperties[$field['key']] = $this->model->{$field['key']} ?? null;
            } elseif (isset($field['field']['default'])) {
                $this->formProperties[$field['key']] = $field['field']['default'];
            } else {
                $this->formProperties[$field['key']] = null;
            }
            // define a property in formProperties array if field is search-picker (e.g.: foo -> foo_search_picker)
            if ($field['field']['type'] === 'search-picker') {
                $this->formProperties[$field['key'].'_search_picker'] = null;
            }
        }
    }

    /**
     * It can be used to change options, values, formats, etc. after setting the form properties
     */
    protected function afterFormProperties(): void {}

    /**
     * A Livewire component's render method gets called on the initial page load AND every subsequent component update.
     *
     * @return View
     */
    public function render()
    {
        return view('lara-forms-builder::form');
    }

    private function processSaveFunctions(): void
    {
        $allRepeatedFieldsData = [];

        foreach ($this->getFieldKeys(true) as $fieldKey) {
            // Collect all group_repeater_* keys into $allRepeaterData
            if (str_starts_with($fieldKey, $this->groupRepeaterPrefix)) {
                $allRepeatedFieldsData[$fieldKey] = $this->formProperties[$fieldKey];

                continue; // skip individual save
            }

            // For normal fields, call their individual save function
            // saveFoo(), for all fields
            $function = 'save'.Str::of($fieldKey)->studly();
            if (method_exists($this, $function) && array_key_exists($fieldKey, $this->formProperties)) {
                $this->$function($this->formProperties[$fieldKey]);
            }
        }

        // Call saveGroupRepeater once with all repeater fields
        if (method_exists($this, 'saveGroupRepeater')) {
            $this->saveGroupRepeater($allRepeatedFieldsData);
        }
    }

    /**
     * It can be used to add extra validation rules
     */
    protected function extraValidate(array $validatedData = []): bool
    {
        return true;
    }

    /**
     * Check if the user is authorized to submit the form
     */
    protected function canSubmit(): bool
    {
        return ($this->model->exists)
            ? auth()->user()->can('update', $this->model)
            : auth()->user()->can('create', $this->model::class);
    }

    /**
     * Trim leading/trailing whitespace of free-text fields (input, textarea) before validation.
     * Livewire requests skip Laravel's TrimStrings middleware, so this is not done automatically.
     * Done on submit/step change only: trimming on every update would eat spaces while typing.
     * Skips password inputs, readOnly fields and fields with 'trim' => false; disabled globally via the 'trim_strings' config.
     */
    protected function trimFormProperties(): void
    {
        if (! config('lara-forms-builder.trim_strings', true)) {
            return;
        }

        // Read from $this->fields (via getFieldsFlat(true)), so runtime changes like readOnly and repeated groups count.
        foreach ($this->getFieldsFlat(true) as $item) {
            $key = $item['key'];
            $field = $item['field'];

            if (! in_array($field['type'] ?? null, ['input', 'textarea'], true)
                || ($field['inputType'] ?? null) === 'password'
                || ($field['readOnly'] ?? false) === true
                || ($field['trim'] ?? true) === false
                || ! is_string($this->formProperties[$key] ?? null)
                || $this->formProperties[$key] === ''
            ) {
                continue;
            }

            $trimmed = $this->trimString($this->formProperties[$key]);

            // Whitespace-only becomes null, like an emptied field in updated(); an untouched '' from the model stays ''.
            $this->formProperties[$key] = $trimmed === '' ? null : $trimmed;
        }
    }

    /**
     * Trim whitespace including non-breaking and zero-width spaces (common when pasting from Word/Excel),
     * like Laravel's TrimStrings middleware.
     */
    private function trimString(string $value): string
    {
        // Always true on recent Laravel, but needed for older supported versions.
        // @phpstan-ignore-next-line
        if (method_exists(Str::class, 'trim')) {
            return Str::trim($value);
        }

        // Fallback for Laravel versions without Str::trim() (10.x, early 11.x); with /u, \s also matches U+00A0.
        return preg_replace('~^[\s\x{FEFF}\x{200B}]+|[\s\x{FEFF}\x{200B}]+$~u', '', $value) ?? trim($value);
    }

    /**
     * Submit the form (validation, create or update the model, etc.)
     */
    protected function submit(): bool
    {

        if (! $this->canSubmit()) {
            $this->addError('formSubmit', __('You are not authorized to perform this action.'));

            return false;
        }

        $this->trimFormProperties();

        if ($this->scrollToFirstError) {
            $this->dispatch('scroll-to-first-error');
        }

        // Multi-step: validate every step before saving; runs before validate() so it can route to the first invalid step.
        if ($this->isMultiStepForm() && ! $this->validateAllStepsBeforeSave()) {
            return false;
        }

        $validatedData = $this->validate();

        $validatedData = $validatedData['formProperties'];

        if (! $this->extraValidate($validatedData)) {
            return false;
        }

        if ($this->confirmBeforeSubmit && $this->mode != 'confirm') {
            foreach ($validatedData as $key => $value) {
                $this->model->$key = $value;
            }
            $this->mode = 'confirm';
            $this->dispatch('formMode', $this->mode);

            return false;
        }

        // create or update the model
        $this->success($validatedData);

        // it could be used to save relations or do other things after saving the model, saveFoo() method
        $this->processSaveFunctions();

        return true;
    }

    /**
     * Create or update a model
     */
    protected function success($model_fields_data): void
    {
        filled($this->model) && $this->model->exists ? $this->onUpdateModel($model_fields_data) : $this->onCreateModel($model_fields_data);
    }

    /**
     * Create a model
     */
    protected function onCreateModel($validatedData): void
    {
        $this->model = $this->model::create($validatedData);
    }

    /**
     * Update a model
     */
    protected function onUpdateModel($validatedData): void
    {
        $this->model->update($validatedData);
    }

    /**
     * Reset the value of a field
     */
    public function resetValue($fieldKey): void
    {
        $this->formProperties[$fieldKey] = null;
        $this->{$fieldKey.'_preview'} = null;
        if ($this->model) {
            $this->model->{$fieldKey} = null;
        }
    }

    /**
     * After clicking on the submit button (submit the form, show success message and callback)
     */
    public function checkAndSave()
    {
        // Trim before submit(), so an overridden submit() sees clean values before calling parent::submit().
        $this->trimFormProperties();

        if ($this->submit() && count($this->getErrorBag()->getMessages()) == 0) {
            $this->successMessage();
            $this->responseCallBack();
        }
    }

    /**
     * Switch to edit mode
     */
    public function switchToEditMode()
    {
        return redirect()->route(Str::plural(Str::lcfirst(class_basename(get_class($this->model)))).'.edit', $this->model);
    }

    /**
     * Display a (generic or custom) success message
     */
    protected function successMessage()
    {
        if ($this->customSuccessMessage != '') {
            $message = $this->customSuccessMessage;
        } else {
            $modelName = Str::lcfirst(class_basename(get_class($this->model)));
            $customMessageKey = 'A new '.$modelName.' has been created successfully.';
            $message = trans('A new entry has been created successfully.');
            if ($this->mode == 'update') {
                $customMessageKey = 'The '.$modelName.' has been updated successfully.';
                $message = trans('Changes were saved successfully.');
            }

            if (Lang::has($customMessageKey)) {
                $message = trans($customMessageKey);
            }
        }

        if ($this->hasSession) {
            session()->flash('flash.banner', $message);
            session()->flash('flash.bannerStyle', 'success');
        } else {
            $this->dispatch('banner-message',
                style: 'success',
                message: $message,
            );
        }
    }

    public function cancelOrBack()
    {
        if ($this->mode == 'confirm') {
            $this->mode = null;
            $this->dispatch('formMode', $this->mode);

            return null;
        }

        return $this->cancel();
    }

    /**
     * Set the related value of selected search picker option
     */
    public function setSearchPickerValue($value, $key): void
    {
        $this->formProperties[$key] = $value;
        $this->formProperties[$key.'_search_picker'] = null;
        if (isset($this->{Str::camel($key).'Options'})) {
            $this->reset(Str::camel($key).'Options');
        }
    }

    protected function searchPickerOptions($name, $value): void
    {
        // call proper get***Options() function if field is search-picker
        if (str_contains($name, '_search_picker')) {
            foreach ($this->getFieldsFlat() as $fieldFlat) {
                if ($fieldFlat['field']['type'] === 'search-picker' && $name === 'formProperties.'.$fieldFlat['key'].'_search_picker') {
                    $searchPickerTerm = trim($value);
                    $searchOptionsPropertyName = Str::camel($fieldFlat['key']).'Options';
                    if ($searchPickerTerm) {
                        $functionName = 'get'.ucfirst($searchOptionsPropertyName);
                        if (method_exists($this, $functionName)) {
                            $this->$searchOptionsPropertyName = $this->$functionName($searchPickerTerm);
                        }
                    } else {
                        $this->reset($searchOptionsPropertyName);
                    }
                }
            }
        }
    }

    public function updated($name, $value)
    {
        if ($name !== 'activeTab') {
            $propertyName = explode('.', $name)[1];

            // set empty string to null
            if ($value === '') {
                $this->formProperties[$propertyName] = null;
            }

            $propertyNameInCamelCase = Str::camel($propertyName);
            $updatedFunctionName = 'updated'.ucfirst($propertyNameInCamelCase);
            if (method_exists($this, $updatedFunctionName)) {
                $this->$updatedFunctionName($value);
            }

            // search-picker
            $this->searchPickerOptions($name, $value);
        }
    }

    /**
     * Resolve group metadata used by fields.blade.php
     */
    public function resolveGroupMeta(array $field, string $groupWrapperClass, ?string $mode = null): array
    {
        $groupInfo = $field['group_info'] ?? [];
        $visibility = $groupInfo['visibility'] ?? [];
        $isAccordion = (bool) ($visibility['accordion'] ?? false);
        $controlledBy = $visibility['controlled_by'] ?? null;
        $controllerField = null;

        if ($isAccordion && $controlledBy && is_array($field['fields'] ?? null)) {
            foreach ($field['fields'] as $groupFieldKey => $groupField) {
                if (! is_array($groupField)) {
                    continue;
                }
                $resolvedGroupFieldKey = is_string($groupFieldKey) ? $groupFieldKey : ($groupField['key'] ?? null);
                if ($resolvedGroupFieldKey === $controlledBy) {
                    $controllerField = $groupField;
                    break;
                }
            }
        }

        $useToggle = ($controllerField['type'] ?? null) === 'yes-no-toggle-switch';
        $controllerDefault = $controllerField['default'] ?? null;
        $visibilityDefault = $visibility['default'] ?? null;
        $initialAccordionValue = $controllerDefault ?? $visibilityDefault;
        $accordionOpenValue = 1;
        $accordionClosedValue = 0;
        if ($useToggle) {
            $toggleOptions = $controllerField['options'] ?? [0 => __('No'), 1 => __('Yes')];
            $toggleValues = array_keys($toggleOptions);
            $accordionClosedValue = $toggleValues[0] ?? 0;
            $accordionOpenValue = $toggleValues[1] ?? 1;
            if (is_bool($initialAccordionValue)) {
                $initialAccordionValue = $initialAccordionValue ? $accordionOpenValue : $accordionClosedValue;
            }
        }

        $currentAccordionValue = ($controlledBy && array_key_exists($controlledBy, $this->formProperties))
            ? $this->formProperties[$controlledBy]
            : $initialAccordionValue;

        $initialAccordionOpen = $useToggle
            ? ((string) $currentAccordionValue === (string) $accordionOpenValue || in_array($currentAccordionValue, [true, 1, '1'], true))
            : in_array($currentAccordionValue, [true, 1, '1'], true);

        $isReadonlyMode = ($mode == 'view' || $mode == 'confirm') || (($controllerField['readOnly'] ?? false) ?: false);

        $resolvedGroupWrapperClass = $groupWrapperClass;
        $customGroupWrapperClass = $groupInfo['group_wrapper_class'] ?? null;
        $isGroupWrapperClassDefault = $groupInfo['default_group_wrapper_class'] ?? true;
        if (! empty($customGroupWrapperClass)) {
            $resolvedGroupWrapperClass = ! $isGroupWrapperClassDefault ? $customGroupWrapperClass : $resolvedGroupWrapperClass.' '.$customGroupWrapperClass;
        }

        return [
            'groupInfo' => $groupInfo,
            'isAccordion' => $isAccordion,
            'controlledBy' => $controlledBy,
            'controllerField' => $controllerField,
            'useToggle' => $useToggle,
            'initialAccordionValue' => $initialAccordionValue,
            'initialAccordionOpen' => $initialAccordionOpen,
            'accordionOpenValue' => $accordionOpenValue,
            'isReadonlyMode' => $isReadonlyMode,
            'resolvedGroupWrapperClass' => $resolvedGroupWrapperClass,
        ];
    }

    /**
     * Get the default css classes for the wrapper of group of fields
     */
    protected function getDefaultGroupWrapperClass(): string
    {
        return config('lara-forms-builder.default_group_wrapper_class');
    }

    /**
     * Get the default css classes for the wrapper of field
     */
    protected function getDefaultFieldWrapperClass(): string
    {
        return config('lara-forms-builder.default_field_wrapper_class');
    }

    /**
     * Get the css classes for footer buttons wrapper
     */
    protected function getFooterButtonsWrapperClasses(): string
    {
        return config('lara-forms-builder.footer_buttons_wrapper_classes');
    }

    /**
     * Get the css classes for header buttons wrapper
     */
    protected function getHeaderButtonsWrapperClasses(): string
    {
        return config('lara-forms-builder.header_buttons_wrapper_classes') ?? 'lfb-header-buttons-wrapper';
    }

    /**
     * Get the css classes for primary button
     */
    protected function getPrimaryButtonClasses(): string
    {
        return config('lara-forms-builder.primary_button_classes');
    }

    /**
     * Get the css classes for secondary button
     */
    protected function getSecondaryButtonClasses(): string
    {
        return config('lara-forms-builder.secondary_button_classes');
    }

    /**
     * Get the css classes for the wrapper of error messages of card fields
     */
    protected function getDefaultCardFieldErrorWrapperClasses(): string
    {
        return config('lara-forms-builder.card_field_error_wrapper_classes');
    }

    /**
     * Get the css classes for the wrapper error fields
     */
    protected function getDefaultFieldErrorWrapperClasses(): string
    {
        return config('lara-forms-builder.field_error_wrapper_classes');
    }

    /**
     * @throws Exception
     */
    public function processGroupRepeating(string|int $groupId): void
    {
        $repeatedGroups = $this->collectRepeatedGroups($groupId);
        $lastRepeatedGroup = $repeatedGroups->last() ?? [];
        $lastRepeatedGroupIndex = $repeatedGroups->keys()->last();
        $lastPostfixNumericIndex = $lastRepeatedGroup !== []
            ? $this->resolveLastPostfixNumericIndex($lastRepeatedGroup)
            : null;
        $tabIndex = isset($this->hasTabs) && $this->hasTabs === true
            ? $this->findTabIndexForGroup($groupId)
            : null;

        if ($lastRepeatedGroup === [] || $lastRepeatedGroupIndex === null || $lastPostfixNumericIndex === null) {
            throw new Exception("Group not found check the provided 'repeater' => ['group_id' => 'developers'] property");
        }

        // Init the new repeated group
        $newRepeatedGroup['group_info'] = $lastRepeatedGroup['group_info'];

        // Get repeatable fields that start with the $groupRepeaterPrefix (e.g.: 'group_repeater_foo_3')
        $repeatableGroupFields = collect($lastRepeatedGroup['fields'])->filter(fn ($field, $key) => str_starts_with($key, $this->groupRepeaterPrefix));

        // Duplicate each repeatable field
        foreach ($repeatableGroupFields as $key => $field) {
            // Remove the numeric suffix (_3) to get the base name of the field (e.g.: group_repeater_foo_3 -> group_repeater_foo)
            $baseNameWithoutIndex = substr($key, 0, -2);

            $newKey = $baseNameWithoutIndex.'_'.$lastPostfixNumericIndex + 1;

            // add the repeated field
            $newRepeatedGroup['fields'][$newKey] = $field;
            // Initialize the repeated field in the $formProperties array
            $this->formProperties[$newKey] = null;
            if ($field['type'] === 'yes-no-toggle-switch') {
                $this->formProperties[$newKey] = false;
            }
            // Set the validation rules depending on the base field
            $this->rules['formProperties.'.$newKey] = $this->rules['formProperties.'.$key];
            // Set the validation attributes depending on the base field
            $this->validationAttributes['formProperties.'.$newKey] = $this->getFieldValidationAttribute($field, $key);
        }

        if (isset($this->hasTabs) && $this->hasTabs === true) {
            // Add the new repeated group to the $this->fields[$tabIndex]['content'] array directly after the last repeated group
            array_splice($this->fields[$tabIndex]['content'], $lastRepeatedGroupIndex + 1, 0, [$newRepeatedGroup]);
            $this->initSteps();
        } else {
            // Add the new repeated group to the $this->fields array directly after the last repeated group
            array_splice($this->fields, $lastRepeatedGroupIndex + 1, 0, [$newRepeatedGroup]);
        }
    }

    public function deleteRepeatedGroup(int $groupIndex, string|int $groupId): void
    {
        if (isset($this->hasTabs) && $this->hasTabs === true) {
            $targetTabIndex = $this->findTabIndexForGroup($groupId);
            $repeatedGroupToDelete = $this->fields[$targetTabIndex]['content'][$groupIndex];
        } else {
            $repeatedGroupToDelete = $this->fields[$groupIndex];
        }

        $repeatedFieldKeysToDelete = array_keys($repeatedGroupToDelete['fields']);

        if (isset($this->hasTabs) && $this->hasTabs === true) {
            // Remove the group from $this->fields content array and reindex it
            unset($this->fields[$targetTabIndex]['content'][$groupIndex]);
            // TODO: Check if the reindex is needed.
            $this->fields[$targetTabIndex]['content'] = array_values($this->fields[$targetTabIndex]['content']);
        } else {
            // Remove the group from $this->fields array and reindex it
            unset($this->fields[$groupIndex]);
            // TODO: Check if the reindex is needed.
            $this->fields = array_values($this->fields);
        }
        // Remove fields keys from formProperties, rules, and validationAttributes
        foreach ($repeatedFieldKeysToDelete as $key) {
            unset($this->formProperties[$key]);
            unset($this->rules["formProperties.$key"]);
            unset($this->validationAttributes["formProperties.$key"]);
        }
    }

    private function collectRepeatedGroups(string|int $groupId): Collection
    {
        if (isset($this->hasTabs) && $this->hasTabs === true) {
            $repeatedGroups = collect();
            foreach ($this->fields as $tab) {
                foreach ($tab['content'] as $groupIndex => $group) {
                    if (isset($group['group_info']['repeater']['group_id']) && $group['group_info']['repeater']['group_id'] === $groupId) {
                        $repeatedGroups[$groupIndex] = $group;
                    }
                }
            }

            return $repeatedGroups;
        }

        return collect($this->fields)
            ->filter(fn ($group) => isset($group['group_info']['repeater']['group_id']) && $group['group_info']['repeater']['group_id'] === $groupId);
    }

    private function resolveLastPostfixNumericIndex(array $group): ?int
    {
        $lastPostfixNumericIndex = null;

        if (isset($group['fields'])) {
            foreach ($group['fields'] as $fieldKey => $field) {
                if (str_starts_with($fieldKey, $this->groupRepeaterPrefix)) {
                    if (preg_match('/_(\d+)$/', $fieldKey, $matches)) {
                        $lastPostfixNumericIndex = (int) $matches[1]; // only parse numeric suffix
                    } else {
                        throw new Exception('Use numeric postfix for repeated fields keys (e.g.: '.$this->groupRepeaterPrefix.'foo_0)');
                    }
                }
            }
        }

        return $lastPostfixNumericIndex;
    }

    private function findTabIndexForGroup(string|int $groupId): ?int
    {
        foreach ($this->fields as $tabIndex => $tab) {
            foreach ($tab['content'] as $group) {
                if (isset($group['group_info']['repeater']['group_id']) && $group['group_info']['repeater']['group_id'] === $groupId) {
                    return $tabIndex;
                }
            }
        }

        return null;
    }

    public function isLastRepeatedGroup(string|int $groupId, string|int $fieldKey): bool
    {
        return $fieldKey === $this->collectRepeatedGroups($groupId)->keys()->last();
    }

    public function getRepeatedGroupsCount(string|int $groupId): int
    {
        return $this->collectRepeatedGroups($groupId)->count();
    }
}
