<?php
namespace App\Form;

use App\Entity\Task;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TaskType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'Title', 'attr' => ['placeholder' => 'New task title', 'maxlength' => 80, 'autocomplete' => 'off']])
            ->add('project', TextType::class, ['label' => 'Project', 'attr' => ['placeholder' => 'Project', 'maxlength' => 40, 'autocomplete' => 'off']])
            ->add('priority', ChoiceType::class, [
                'label' => 'Priority',
                'choices' => ['Low' => 'low', 'Normal' => 'normal', 'High' => 'high'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Task::class]);
    }
}
