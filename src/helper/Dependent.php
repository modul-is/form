<?php

declare(strict_types = 1);

/**
 * Based on NasExt extensions of Nette Framework
 * Copyright (c) 2013 Dusan Hudak (http://dusan-hudak.com)
 */

namespace ModulIS\Form\Helper;

use Nette\Application\UI\Presenter;

trait Dependent
{
	/** @var array<\Nette\Forms\Controls\BaseControl> */
	protected array $parents = [];

	/** @var ?\Closure(array<string, mixed>): mixed */
	private ?\Closure $dependentCallback = null;

	private bool $disabledWhenEmpty = false;

	private mixed $tempValue = null;


	public function getControl(): \Nette\Utils\Html
	{
		$this->tryLoadItems();

		$attrs = [];
		$control = parent::getControl();

		$parents = [];

		foreach($this->parents as $parent)
		{
			$parents[$this->getNormalizeName($parent)] = $parent->getHtmlId();
		}

		$presenter = $this->lookup(Presenter::class);

		$attrs['data-dependentselectbox-parents'] = \Nette\Utils\Json::encode($parents);
		$attrs['data-dependentselectbox'] = $presenter->link($this->lookupPath(Presenter::class) . \Nette\ComponentModel\Component::NameSeparator . \ModulIS\Form\Dial\SignalDial::Load . '!');

		$control->addAttributes($attrs);
		return $control;
	}


	private function tryLoadItems(): void
	{
		if($this->parents !== array_filter($this->parents, fn($p) => !$p->hasErrors()))
		{
			return;
		}

		$parentsValues = [];

		foreach($this->parents as $parent)
		{
			$parentsValues[$parent->getName()] = $parent->getValue();
		}

		$data = $this->getDependentData([$parentsValues]);
		$items = $data->getItems();

		if($this->getForm()->isSubmitted())
		{
			$this->setValue($this->value);
		}
		elseif($this->tempValue !== null)
		{
			$this->setValue($this->tempValue);
		}
		else
		{
			$this->setValue($data->getValue());
		}

		if(count($items) > 0)
		{
			$this->loadHttpData();

			$this->setItems($items);

			$prompt = $data->getPrompt() ?: $this->getPrompt();

			if($prompt)
			{
				$this->setPrompt($prompt);
			}
		}
		else
		{
			if($this->disabledWhenEmpty === true && !$this->isDisabled())
			{
				$this->setDisabled();
			}
		}
	}


	public function getValue(): mixed
	{
		$this->tryLoadItems();

		if(!$this->isSubmittedValueOffered())
		{
			return null;
		}

		if(!in_array($this->tempValue, [null, '', []], true))
		{
			return $this->tempValue;
		}

		return parent::getValue();
	}


	public function setValue(mixed $value): static
	{
		$this->tempValue = $value;
		return $this;
	}


	public function setItems(array $items, bool $useKeys = true): static
	{
		parent::setItems($items, $useKeys);

		if(!in_array($this->tempValue, [null, '', []], true) && $this->isSubmittedValueOffered())
		{
			parent::setValue($this->tempValue);
		}

		return $this;
	}


	public function validate(): void
	{
		parent::validate();

		$this->validateOffered();
	}


	private function validateOffered(): void
	{
		if($this->dependentCallback !== null)
		{
			$this->tryLoadItems();
		}

		if(!$this->isDisabled() && !$this->isSubmittedValueOffered())
		{
			$this->addError(\Nette\Forms\Validator::$messages[\Nette\Forms\Controls\SelectBox::Valid]);
		}
	}


	/**
	 * Submitted value has to be one of the items (for a dependent select the items of the submitted parents) -
	 * a forged request or a stale page can send anything, such a value is dropped and reported by validate()
	 */
	private function isSubmittedValueOffered(): bool
	{
		$form = $this->getForm(false);

		if($form === null || !$form->isAnchored() || !$form->isSubmitted())
		{
			return true;
		}

		/**
		 * Items of a dependent select are not loaded while a parent is invalid - the form fails on the parent
		 */
		foreach($this->parents as $parent)
		{
			if($parent->hasErrors())
			{
				return true;
			}
		}

		foreach((array) $this->getHttpData(\Nette\Forms\Form::DataText) as $value)
		{
			if($value !== '' && !array_key_exists($value, $this->getItems()))
			{
				return false;
			}
		}

		return true;
	}


	/**
	 * Handles the Load signal - sends items for current parent values to dependentSelect.js
	 */
	private function sendDependentPayload(Presenter $presenter): void
	{
		$parentsValues = [];

		foreach($this->parents as $parent)
		{
			$parent->setValue($presenter->getParameter($this->getNormalizeName($parent)));

			$parentsValues[$parent->getName()] = $parent->getValue();
		}

		$data = $this->getDependentData([$parentsValues]);

		$presenter->payload->dependentselectbox = [
			'id' => $this->getHtmlId(),
			'items' => $data->getPreparedItems(is_array($this->disabled) ? $this->disabled : []),
			'value' => $data->getValue(),
			'prompt' => $this->translate($data->getPrompt() ?: $this->getPrompt()),
			'disabledWhenEmpty' => $this->disabledWhenEmpty
		];

		$presenter->sendPayload();
	}


	/**
	 * @param list<mixed> $args
	 */
	private function getDependentData(array $args = []): DependentData
	{
		if($this->dependentCallback === null)
		{
			throw new \Nette\InvalidStateException('Dependent callback for "' . $this->getHtmlId() . '" must be set!');
		}

		$dependentData = call_user_func_array($this->dependentCallback, $args);

		if(!($dependentData instanceof DependentData))
		{
			throw new \Nette\InvalidStateException('Callback for "' . $this->getHtmlId() . '" must return ' . DependentData::class . ' instance!');
		}

		return $dependentData;
	}


	/**
	 * @param callable(array<string, mixed>): DependentData $callback
	 */
	public function setDependentCallback(callable $callback): static
	{
		$this->dependentCallback = $callback(...);

		return $this;
	}


	public function setDisabledWhenEmpty(bool $value = true): static
	{
		$this->disabledWhenEmpty = $value;

		return $this;
	}


	private function getNormalizeName(\Nette\Forms\Controls\BaseControl $parent): string
	{
		return str_replace('-', '_', (string) $parent->getHtmlId());
	}
}
