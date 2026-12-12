<?php

return [

    'label' => 'Користувач',

    'count' => ':count користувач|:count користувачі|:count користувачів',

    'index' => [
        'title' => 'Користувачі',
        'filter_by_role' => 'Фільтр за роллю',
        'columns' => [
            'user' => 'Користувач',
            'email' => 'Email',
            'roles' => 'Ролі',
            'locale' => 'Мова',
            'created_at' => 'Створено',
        ],
        'no_roles' => 'Без ролей',
        'you' => 'Ви',
    ],

    'form' => [
        'account' => 'Обліковий запис',
        'name' => 'Ім’я',
        'email' => 'Email',
        'password' => 'Пароль',
        'password_keep' => 'Під час редагування залиште порожнім, щоб не змінювати пароль.',
        'locale' => 'Мова інтерфейсу',
        'locale_default' => 'Як на сайті',
        'roles' => 'Ролі',
        'roles_description' => 'Ролі визначають, що користувач може робити в адмін-панелі.',
        'role_unavailable' => 'Ви не можете призначати чи знімати цю роль.',
        'own_roles_locked' => 'Ви не можете змінювати власні ролі.',
        'email_verified' => 'Email підтверджено',
        'email_verified_description' => 'Позначити адресу email як підтверджену.',
    ],

    'errors' => [
        'cannot_delete_self' => 'Тут не можна видалити власний обліковий запис.',
        'cannot_delete_last_super_admin' => 'Останнього суперадміністратора видалити не можна.',
        'cannot_remove_last_super_admin' => 'Не можна зняти роль суперадміністратора з останнього суперадміністратора.',
        'cannot_manage_super_admin' => 'Керувати суперадміністраторами може лише суперадміністратор.',
        'cannot_change_own_roles' => 'Ви не можете змінювати власні ролі.',
        'cannot_assign_role' => 'Ви не можете призначити роль «:role», бо вона має права, яких немає у вас.',
    ],

];
