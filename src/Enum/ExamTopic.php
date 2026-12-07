<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Lists the 14 official topics of the Symfony 8 certification exam (certification.symfony.com/exams/symfony.html).
 */
enum ExamTopic: string
{
    case Php = 'php';
    case Http = 'http';
    case SymfonyArchitecture = 'symfony_architecture';
    case Controllers = 'controllers';
    case Routing = 'routing';
    case Twig = 'twig';
    case Forms = 'forms';
    case DataValidation = 'data_validation';
    case DependencyInjection = 'dependency_injection';
    case Security = 'security';
    case Messenger = 'messenger';
    case Console = 'console';
    case AutomatedTests = 'automated_tests';
    case Miscellaneous = 'miscellaneous';

    /**
     * Returns the topic name as the exam page writes it.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::Http => 'HTTP',
            self::SymfonyArchitecture => 'Symfony Architecture',
            self::Controllers => 'Controllers',
            self::Routing => 'Routing',
            self::Twig => 'Templating with Twig',
            self::Forms => 'Forms',
            self::DataValidation => 'Data Validation',
            self::DependencyInjection => 'Dependency Injection',
            self::Security => 'Security',
            self::Messenger => 'Messenger',
            self::Console => 'Console',
            self::AutomatedTests => 'Automated Tests',
            self::Miscellaneous => 'Miscellaneous',
        };
    }
}
